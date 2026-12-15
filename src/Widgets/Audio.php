<?php

namespace Dcat\Admin\Widgets;

use Dcat\Admin\Widgets\Concerns\ResolvesMediaUrl;
use Throwable;

/**
 * 统一音频展示组件.
 *
 * 使用轻量主题化紧凑播放条替代浏览器原生 <audio controls>：
 * - 点击播放时按需加载，不浪费首屏带宽；
 * - 跨行与跨视频全局互斥播放，避免串音；
 * - 支持进度拖拽、已知时长预设、可选下载与 PJAX 切页自动停止。
 */
class Audio extends Widget
{
    use ResolvesMediaUrl;

    /**
     * 音频路径或完整 URL.
     *
     * @var string|null
     */
    protected $src;

    /**
     * 音频名称或无障碍标签.
     *
     * @var string|null
     */
    protected $title;

    /**
     * 预设总时长（支持秒数或已格式化字符串如 01:35）.
     *
     * @var int|float|string|null
     */
    protected $duration;

    /**
     * 播放条宽度（像素或 CSS 宽度如 100%）.
     *
     * @var int|string
     */
    protected $width = 240;

    /**
     * 是否显示下载图标.
     *
     * @var bool
     */
    protected $download = false;

    /**
     * 无音频时的占位 HTML.
     *
     * @var string
     */
    protected $emptyHtml = '';

    /**
     * @param  string|null  $src
     * @param  string  $server
     */
    public function __construct(?string $src = null, string $server = '')
    {
        $this->src($src);
        $this->server($server);
    }

    /**
     * 设置音频路径或完整 URL.
     *
     * @param  string|null  $src
     * @return $this
     */
    public function src(?string $src)
    {
        $this->src = $src;

        return $this;
    }

    /**
     * 设置音频标题/无障碍描述.
     *
     * @param  string|null  $title
     * @return $this
     */
    public function title(?string $title)
    {
        $this->title = $title;

        return $this;
    }

    /**
     * 设置预设时长（秒数或时间字符串），未播放前即可展示总时长.
     *
     * @param  int|float|string|null  $duration
     * @return $this
     */
    public function duration($duration)
    {
        $this->duration = $duration;

        return $this;
    }

    /**
     * 设置播放条宽度.
     *
     * @param  int|string  $width
     * @return $this
     */
    public function width($width)
    {
        $this->width = $width;

        return $this;
    }

    /**
     * 设置是否展示下载按钮.
     *
     * @param  bool  $download
     * @return $this
     */
    public function download(bool $download = true)
    {
        $this->download = $download;

        return $this;
    }

    /**
     * 设置为空时的占位内容.
     *
     * @param  string  $html
     * @return $this
     */
    public function empty(string $html)
    {
        $this->emptyHtml = $html;

        return $this;
    }

    /**
     * 渲染紧凑音频播放条 HTML.
     *
     * @return string
     */
    public function html()
    {
        if ($this->src === null || trim($this->src) === '') {
            return $this->emptyHtml;
        }

        try {
            $url = $this->resolveMediaUrl($this->src);
        } catch (Throwable) {
            return '<span class="text-danger">'.e(trans('admin.media_load_failed')).'</span>';
        }

        if ($url === '') {
            return $this->emptyHtml;
        }

        $width = $this->formatCssDimension($this->width);
        $durationText = $this->formatDuration($this->duration);
        $initialTime = $durationText !== '' ? '00:00 / '.$durationText : '00:00';
        $playLabel = $this->title ? $this->title : trans('admin.play');
        $downloadLabel = trans('admin.download');

        $downloadHtml = $this->download
            ? '<a class="dcat-audio-download" href="'.e($url).'" target="_blank" rel="noopener noreferrer" download title="'.e($downloadLabel).'" aria-label="'.e($downloadLabel).'">'
                .'<i class="feather icon-download" aria-hidden="true"></i>'
                .'</a>'
            : '';

        return '<div class="dcat-audio-player"'
            .' style="width:'.e($width).';max-width:100%;"'
            .' data-dcat-audio-player="1"'
            .' data-dcat-audio-src="'.e($url).'"'
            .' data-dcat-audio-duration="'.e($durationText).'">'
            .'<button type="button" class="dcat-audio-toggle" data-dcat-audio-toggle="1" aria-label="'.e($playLabel).'">'
            .'<i class="feather icon-play" aria-hidden="true"></i>'
            .'</button>'
            .'<input type="range" class="dcat-audio-progress" data-dcat-audio-seek="1" min="0" max="100" step="0.1" value="0" aria-label="'.e(trans('admin.audio')).'" />'
            .'<span class="dcat-audio-time" data-dcat-audio-time="1">'.e($initialTime).'</span>'
            .$downloadHtml
            .'</div>';
    }

    /**
     * 将秒数格式化为 mm:ss 或 hh:mm:ss.
     *
     * @param  int|float|string|null  $duration
     * @return string
     */
    protected function formatDuration($duration): string
    {
        if ($duration === null || $duration === '') {
            return '';
        }

        if (is_string($duration) && ! is_numeric($duration)) {
            return trim($duration);
        }

        $totalSeconds = max(0, (int) round((float) $duration));
        $hours = intdiv($totalSeconds, 3600);
        $minutes = intdiv($totalSeconds % 3600, 60);
        $seconds = $totalSeconds % 60;

        if ($hours > 0) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $seconds);
        }

        return sprintf('%02d:%02d', $minutes, $seconds);
    }
}
