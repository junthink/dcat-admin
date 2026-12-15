// Dcat Admin 统一媒体运行时：单例视频弹窗、审核行内视频互斥、紧凑音频播放条与 PJAX 清理

let $ = jQuery;
let $document = $(document);
let NS = '.dcatMedia';

/**
 * 将秒数格式化为 mm:ss 或 hh:mm:ss
 *
 * @param {number} seconds
 * @returns {string}
 */
function formatTime(seconds) {
    if (!Number.isFinite(seconds) || seconds < 0) {
        return '00:00';
    }
    const total = Math.floor(seconds);
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const secs = total % 60;
    const pad = n => (n < 10 ? '0' + n : String(n));

    if (hours > 0) {
        return `${hours}:${pad(minutes)}:${pad(secs)}`;
    }
    return `${pad(minutes)}:${pad(secs)}`;
}

export default class Media {
    constructor(Dcat) {
        this.dcat = Dcat;
        Dcat.media = this;

        this.$modal = null;
        this.modalVideo = null;
        this.lastVideoTrigger = null;
        this.pendingModalTime = 0;

        this.audio = null;
        this.$activeAudio = null;
        this.pendingAudioSeek = null;

        this.inlineObserver = null;

        this.bindEvents();
        this.observeInlineVideos();
    }

    trans(key, fallback) {
        const lang = this.dcat && this.dcat.lang;
        if (lang && typeof lang.trans === 'function') {
            const val = lang.trans(key);
            if (val && val !== key) {
                return val;
            }
        }
        return fallback;
    }

    bindEvents() {
        const self = this;

        // 1. 弹窗视频触发器点击
        $document.off('click' + NS, '[data-dcat-video-trigger]')
            .on('click' + NS, '[data-dcat-video-trigger]', function (event) {
                event.preventDefault();
                const el = this;
                self.openVideo({
                    src: el.getAttribute('data-dcat-video-src') || '',
                    poster: el.getAttribute('data-dcat-video-poster') || '',
                    title: el.getAttribute('data-dcat-video-title') || '',
                    download: el.getAttribute('data-dcat-video-download') !== '0',
                    autoplay: el.getAttribute('data-dcat-video-autoplay') !== '0',
                    trigger: el,
                });
            });

        // 2. 审核行内视频：原位播放
        $document.off('click' + NS, '[data-dcat-video-inline-play], .dcat-video-inline-cover')
            .on('click' + NS, '[data-dcat-video-inline-play], .dcat-video-inline-cover', function (event) {
                event.preventDefault();
                event.stopPropagation();
                const $container = $(this).closest('[data-dcat-video-inline]');
                if ($container.length) {
                    self.playInlineVideo($container, false);
                }
            });

        // 3. 审核行内视频：右上角一键放大至单例 Modal（同步当前播放进度）
        $document.off('click' + NS, '[data-dcat-video-expand]')
            .on('click' + NS, '[data-dcat-video-expand]', function (event) {
                event.preventDefault();
                event.stopPropagation();
                const $container = $(this).closest('[data-dcat-video-inline]');
                if (!$container.length) {
                    return;
                }
                const el = $container[0];
                const inlineVideo = el.querySelector('video.dcat-video-inline-player');
                const currentTime = inlineVideo && Number.isFinite(inlineVideo.currentTime) ? inlineVideo.currentTime : 0;
                if (inlineVideo) {
                    inlineVideo.pause();
                }

                self.openVideo({
                    src: el.getAttribute('data-dcat-video-src') || '',
                    poster: el.getAttribute('data-dcat-video-poster') || '',
                    title: el.getAttribute('data-dcat-video-title') || '',
                    download: el.getAttribute('data-dcat-video-download') !== '0',
                    autoplay: true,
                    currentTime: currentTime,
                    trigger: this,
                });
            });

        // 4. 可选：审核行内视频鼠标悬停静音预览（仅当 data-dcat-hover-preview="1" 时生效）
        $document.off('mouseenter' + NS + ' mouseleave' + NS, '[data-dcat-video-inline][data-dcat-hover-preview="1"]')
            .on('mouseenter' + NS, '[data-dcat-video-inline][data-dcat-hover-preview="1"]', function () {
                const $container = $(this);
                if (!$container.hasClass('is-user-playing')) {
                    self.playInlineVideo($container, true);
                }
            })
            .on('mouseleave' + NS, '[data-dcat-video-inline][data-dcat-hover-preview="1"]', function () {
                const $container = $(this);
                if (!$container.hasClass('is-user-playing')) {
                    const video = this.querySelector('video.dcat-video-inline-player');
                    if (video) {
                        video.pause();
                    }
                }
            });

        // 5. 紧凑音频播放条：播放/暂停与进度拖拽
        $document.off('click' + NS, '[data-dcat-audio-toggle]')
            .on('click' + NS, '[data-dcat-audio-toggle]', function (event) {
                event.preventDefault();
                const $player = $(this).closest('[data-dcat-audio-player]');
                if ($player.length) {
                    self.toggleAudio($player);
                }
            });

        $document.off('input' + NS + ' change' + NS, '[data-dcat-audio-seek]')
            .on('input' + NS + ' change' + NS, '[data-dcat-audio-seek]', function () {
                const $player = $(this).closest('[data-dcat-audio-player]');
                const percent = parseFloat(this.value);
                if ($player.length && Number.isFinite(percent)) {
                    self.seekAudio($player, percent);
                }
            });

        // 6. PJAX 切页清理与重新观察
        $document.off('pjax:beforeReplace' + NS + ' pjax:complete' + NS)
            .on('pjax:beforeReplace' + NS, () => this.stopAll())
            .on('pjax:complete' + NS, () => this.observeInlineVideos());
    }

    /**
     * 按需创建全页单例视频预览 Modal
     */
    ensureVideoModal() {
        if (this.$modal && this.$modal.length && document.body.contains(this.$modal[0])) {
            return this.$modal;
        }

        const closeText = this.trans('close', 'Close');
        const downloadText = this.trans('download', 'Download');

        const html = `
<div class="modal fade dcat-video-modal" id="dcat-media-video-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" data-dcat-video-modal-title></h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="${closeText}">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="dcat-video-modal-stage">
                    <video class="dcat-video-modal-player" controls playsinline preload="metadata"></video>
                    <div class="dcat-media-error text-danger small" data-dcat-video-modal-error hidden></div>
                </div>
                <div class="dcat-video-modal-actions" data-dcat-video-modal-actions hidden>
                    <a class="btn btn-sm btn-outline-primary" data-dcat-video-modal-download target="_blank" rel="noopener noreferrer" download>
                        <i class="feather icon-download mr-50" aria-hidden="true"></i>${downloadText}
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>`;

        this.$modal = $(html).appendTo(document.body);
        this.modalVideo = this.$modal.find('video.dcat-video-modal-player')[0];

        this.modalVideo.addEventListener('loadedmetadata', () => {
            if (this.pendingModalTime > 0 && Number.isFinite(this.modalVideo.duration) && this.pendingModalTime < this.modalVideo.duration) {
                this.modalVideo.currentTime = this.pendingModalTime;
            }
            this.pendingModalTime = 0;
        });

        this.modalVideo.addEventListener('error', () => {
            if (!this.modalVideo.getAttribute('src')) {
                return;
            }
            this.$modal.find('[data-dcat-video-modal-error]')
                .text(this.trans('media_load_failed', 'Failed to load media.'))
                .prop('hidden', false);
        });

        this.$modal.on('shown.bs.modal' + NS, () => {
            if (this.$modal.data('autoplay') && this.modalVideo && this.modalVideo.getAttribute('src')) {
                this.modalVideo.play().catch(() => {});
            }
        });

        this.$modal.on('hidden.bs.modal' + NS, () => {
            this.resetModalVideo();
            if (this.lastVideoTrigger && document.body.contains(this.lastVideoTrigger)) {
                this.lastVideoTrigger.focus();
            }
            this.lastVideoTrigger = null;
        });

        return this.$modal;
    }

    /**
     * 打开单例视频弹窗
     *
     * @param {object} options
     */
    openVideo(options) {
        const src = options && options.src ? String(options.src) : '';
        if (!src) {
            return;
        }

        const $modal = this.ensureVideoModal();
        this.pauseAll(this.modalVideo);

        this.lastVideoTrigger = options.trigger || null;
        this.pendingModalTime = options.currentTime > 0 ? Number(options.currentTime) : 0;

        const title = options.title || this.trans('video_preview', 'Video Preview');
        $modal.find('[data-dcat-video-modal-title]').text(title);
        $modal.find('[data-dcat-video-modal-error]').text('').prop('hidden', true);

        const $actions = $modal.find('[data-dcat-video-modal-actions]');
        if (options.download !== false) {
            $modal.find('[data-dcat-video-modal-download]').attr('href', src);
            $actions.prop('hidden', false);
        } else {
            $modal.find('[data-dcat-video-modal-download]').removeAttr('href');
            $actions.prop('hidden', true);
        }

        if (options.poster) {
            this.modalVideo.setAttribute('poster', String(options.poster));
        } else {
            this.modalVideo.removeAttribute('poster');
        }
        this.modalVideo.setAttribute('src', src);
        this.modalVideo.load();

        $modal.data('autoplay', options.autoplay !== false);
        $modal.modal('show');
    }

    /**
     * 释放弹窗视频连接与解码状态
     */
    resetModalVideo() {
        if (!this.modalVideo) {
            return;
        }
        this.pendingModalTime = 0;
        this.modalVideo.pause();
        this.modalVideo.removeAttribute('src');
        this.modalVideo.removeAttribute('poster');
        this.modalVideo.load();
    }

    /**
     * 激活并播放审核行内视频
     *
     * @param {jQuery} $container
     * @param {boolean} isHoverPreview
     */
    playInlineVideo($container, isHoverPreview) {
        const el = $container[0];
        const src = el.getAttribute('data-dcat-video-src') || '';
        if (!src) {
            return;
        }

        let video = el.querySelector('video.dcat-video-inline-player');
        if (!video) {
            video = document.createElement('video');
            video.className = 'dcat-video-inline-player';
            video.controls = true;
            video.playsInline = true;
            video.preload = 'auto';
            const poster = el.getAttribute('data-dcat-video-poster');
            if (poster) {
                video.poster = poster;
            }
            video.src = src;

            // 用户直接点击原生控件恢复播放时，仍强制全局互斥
            video.addEventListener('play', () => {
                this.pauseAll(video);
                $container.addClass('is-playing');
            });
            video.addEventListener('pause', () => {
                $container.removeClass('is-playing');
            });
            video.addEventListener('error', () => {
                $container.addClass('is-error');
            });

            el.insertBefore(video, el.firstChild);
            $container.find('.dcat-video-inline-cover').prop('hidden', true);
        }

        video.muted = Boolean(isHoverPreview);
        if (!isHoverPreview) {
            $container.addClass('is-user-playing');
        }

        this.pauseAll(video);
        video.play().catch(() => {});
    }

    /**
     * 监听行内视频是否滚出视口，滚出时自动暂停
     */
    observeInlineVideos() {
        if (this.inlineObserver) {
            this.inlineObserver.disconnect();
            this.inlineObserver = null;
        }

        if (typeof window.IntersectionObserver !== 'function') {
            return;
        }

        const targets = document.querySelectorAll('[data-dcat-video-inline]');
        if (!targets.length) {
            return;
        }

        this.inlineObserver = new window.IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (!entry.isIntersecting) {
                    const video = entry.target.querySelector('video.dcat-video-inline-player');
                    if (video && !video.paused) {
                        video.pause();
                    }
                }
            });
        }, {threshold: 0.15});

        targets.forEach(node => this.inlineObserver.observe(node));
    }

    /**
     * 按需创建全页共享音频实例
     */
    ensureAudio() {
        if (this.audio) {
            return this.audio;
        }

        this.audio = new window.Audio();
        this.audio.preload = 'metadata';

        this.audio.addEventListener('loadedmetadata', () => {
            if (this.pendingAudioSeek !== null && Number.isFinite(this.audio.duration) && this.audio.duration > 0) {
                this.audio.currentTime = (this.pendingAudioSeek / 100) * this.audio.duration;
                this.pendingAudioSeek = null;
            }
            this.syncActiveAudioUI();
        });

        this.audio.addEventListener('timeupdate', () => this.syncActiveAudioUI());

        this.audio.addEventListener('play', () => {
            if (this.$activeAudio) {
                this.$activeAudio.removeClass('is-loading is-error').addClass('is-playing');
                this.updateAudioIcon(this.$activeAudio, true);
            }
        });

        this.audio.addEventListener('pause', () => {
            if (this.$activeAudio) {
                this.$activeAudio.removeClass('is-playing is-loading');
                this.updateAudioIcon(this.$activeAudio, false);
            }
        });

        this.audio.addEventListener('ended', () => {
            if (this.$activeAudio) {
                this.$activeAudio.removeClass('is-playing is-loading');
                this.updateAudioIcon(this.$activeAudio, false);
                this.setAudioProgress(this.$activeAudio, 0);
                this.syncActiveAudioUI(true);
            }
        });

        this.audio.addEventListener('error', () => {
            if (!this.$activeAudio || !this.audio.getAttribute('src')) {
                return;
            }
            this.$activeAudio.removeClass('is-playing is-loading').addClass('is-error');
            this.updateAudioIcon(this.$activeAudio, false);
            this.$activeAudio.find('[data-dcat-audio-time]').text(this.trans('media_load_failed', 'Failed to load media.'));
        });

        return this.audio;
    }

    /**
     * 切换紧凑音频播放条的播放与暂停状态
     *
     * @param {jQuery} $player
     */
    toggleAudio($player) {
        const src = $player.attr('data-dcat-audio-src') || '';
        if (!src) {
            return;
        }

        const audio = this.ensureAudio();
        const isSame = this.$activeAudio && this.$activeAudio[0] === $player[0];

        if (isSame) {
            if (!audio.paused) {
                audio.pause();
            } else {
                this.pauseAll(audio);
                audio.play().catch(() => {});
            }
            return;
        }

        this.resetActiveAudioUI();
        this.pauseAll(audio);

        this.$activeAudio = $player;
        this.pendingAudioSeek = null;
        $player.removeClass('is-error').addClass('is-loading');

        audio.src = src;
        audio.load();
        audio.play().catch(() => {
            $player.removeClass('is-loading');
        });
    }

    /**
     * 拖动或点击进度条跳转播放位置
     *
     * @param {jQuery} $player
     * @param {number} percent
     */
    seekAudio($player, percent) {
        const clamped = Math.max(0, Math.min(100, percent));
        const audio = this.ensureAudio();
        const isSame = this.$activeAudio && this.$activeAudio[0] === $player[0];

        if (isSame && Number.isFinite(audio.duration) && audio.duration > 0) {
            audio.currentTime = (clamped / 100) * audio.duration;
            this.setAudioProgress($player, clamped);
            this.syncActiveAudioUI();
            return;
        }

        this.setAudioProgress($player, clamped);
        this.pendingAudioSeek = clamped;
        this.toggleAudio($player);
    }

    /**
     * 同步当前激活音频条的进度与时间文字
     *
     * @param {boolean} resetCurrent
     */
    syncActiveAudioUI(resetCurrent = false) {
        if (!this.$activeAudio || !this.audio) {
            return;
        }

        const duration = Number.isFinite(this.audio.duration) && this.audio.duration > 0 ? this.audio.duration : 0;
        const current = resetCurrent ? 0 : (Number.isFinite(this.audio.currentTime) ? this.audio.currentTime : 0);
        const presetDuration = this.$activeAudio.attr('data-dcat-audio-duration') || '';
        const durationLabel = duration > 0 ? formatTime(duration) : presetDuration;

        const timeText = durationLabel ? `${formatTime(current)} / ${durationLabel}` : formatTime(current);
        this.$activeAudio.find('[data-dcat-audio-time]').text(timeText);

        if (duration > 0) {
            const percent = Math.min(100, (current / duration) * 100);
            this.setAudioProgress(this.$activeAudio, percent);
        }
    }

    /**
     * 同步进度条值与轨道填充 CSS 变量
     *
     * @param {jQuery} $player
     * @param {number} percent
     */
    setAudioProgress($player, percent) {
        const clamped = Math.max(0, Math.min(100, Number(percent) || 0));
        const formatted = clamped.toFixed(1);
        const $seek = $player.find('[data-dcat-audio-seek]');
        $seek.val(formatted);
        if ($seek[0]) {
            $seek[0].style.setProperty('--dcat-audio-progress', `${formatted}%`);
        }
    }

    /**
     * 重置上一条音频的 UI 状态
     */
    resetActiveAudioUI() {
        if (!this.$activeAudio) {
            return;
        }

        const $prev = this.$activeAudio;
        $prev.removeClass('is-playing is-loading');
        this.updateAudioIcon($prev, false);
        this.setAudioProgress($prev, 0);
        const presetDuration = $prev.attr('data-dcat-audio-duration') || '';
        $prev.find('[data-dcat-audio-time]').text(presetDuration ? `00:00 / ${presetDuration}` : '00:00');
        this.$activeAudio = null;
    }

    updateAudioIcon($player, playing) {
        const $btn = $player.find('[data-dcat-audio-toggle]');
        const $icon = $btn.find('i');
        $icon.toggleClass('icon-play', !playing).toggleClass('icon-pause', playing);
        $btn.attr('aria-label', playing ? this.trans('pause', 'Pause') : this.trans('play', 'Play'));
    }

    /**
     * 暂停页面上除 excludeMedia 外的所有音视频，确保全局互斥不串音
     *
     * @param {HTMLMediaElement|null} excludeMedia
     */
    pauseAll(excludeMedia = null) {
        if (this.audio && this.audio !== excludeMedia && !this.audio.paused) {
            this.audio.pause();
        }

        if (this.modalVideo && this.modalVideo !== excludeMedia && !this.modalVideo.paused) {
            this.modalVideo.pause();
        }

        document.querySelectorAll('video.dcat-video-inline-player').forEach(video => {
            if (video !== excludeMedia && !video.paused) {
                video.pause();
            }
        });
    }

    /**
     * PJAX 切页时停止并释放所有媒体资源
     */
    stopAll() {
        this.pauseAll(null);

        if (this.audio) {
            this.audio.removeAttribute('src');
            this.audio.load();
        }
        this.resetActiveAudioUI();

        if (this.$modal && this.$modal.hasClass('show')) {
            this.$modal.modal('hide');
        }
        this.resetModalVideo();

        if (this.inlineObserver) {
            this.inlineObserver.disconnect();
            this.inlineObserver = null;
        }
    }
}
