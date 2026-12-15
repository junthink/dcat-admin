<?php

namespace Dcat\Admin\Widgets;

use Closure;
use Dcat\Admin\Widgets\Concerns\ResolvesMediaUrl;
use Throwable;

/**
 * 统一视频展示组件.
 *
 * 支持两种列表展示模式：
 * 1. modal（默认）：封面图或首帧缩略图，点击触发全页单例原生 Modal 播放；
 * 2. inline（审核列表模式）：行内固定画框点击原位播放，支持全局互斥、滚出视口暂停及一键弹窗放大。
 */
class Video extends Widget
{
    use ResolvesMediaUrl;

    /**
     * 视频路径或完整 URL.
     *
     * @var string|null
     */
    protected $src;

    /**
     * 视频封面图路径或完整 URL（为空时自动展示视频首帧）.
     *
     * @var string|null
     */
    protected $poster;

    /**
     * 展示模式：modal（缩略图+单例弹窗）或 inline（行内直播）.
     *
     * @var string
     */
    protected $mode = 'modal';

    /**
     * 缩略图或行内画框宽度.
     *
     * @var int|string
     */
    protected $width = 88;

    /**
     * 缩略图或行内画框高度.
     *
     * @var int|string
     */
    protected $height = 88;

    /**
     * 弹窗标题（为空时读取多语言默认值）.
     *
     * @var string|null
     */
    protected $title;

    /**
     * 缩略图底部角标文案（null 使用默认多语言，空字符串则不显示）.
     *
     * @var string|null
     */
    protected $badge;

    /**
     * 弹窗内是否显示下载链接.
     *
     * @var bool
     */
    protected $download = true;

    /**
     * 打开弹窗或点击行内播放时是否自动播放.
     *
     * @var bool
     */
    protected $autoplay = true;

    /**
     * 行内模式是否启用鼠标悬停静音预览（默认关闭，按需开启）.
     *
     * @var bool
     */
    protected $hoverPreview = false;

    /**
     * 自定义播放器渲染钩子（预留给 HLS / DPlayer 等扩展场景）.
     *
     * @var Closure|null
     */
    protected $playerRenderer;

    /**
     * 无视频时的占位 HTML.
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
     * 设置视频路径或完整 URL.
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
     * 设置封面图路径或完整 URL.
     *
     * @param  string|null  $poster
     * @return $this
     */
    public function poster(?string $poster)
    {
        $this->poster = $poster;

        return $this;
    }

    /**
     * 切换为缩略图 + 单例弹窗模式（默认）.
     *
     * @param  int|string|null  $width
     * @param  int|string|null  $height
     * @return $this
     */
    public function modal($width = null, $height = null)
    {
        $this->mode = 'modal';
        if ($width !== null) {
            $this->size($width, $height ?? $width);
        }

        return $this;
    }

    /**
     * 切换为行内直接播放模式（适合内容审核列表）.
     *
     * @param  int|string  $width
     * @param  int|string  $height
     * @return $this
     */
    public function inline($width = 240, $height = 180)
    {
        $this->mode = 'inline';
        $this->size($width, $height);

        return $this;
    }

    /**
     * 设置展示尺寸.
     *
     * @param  int|string  $width
     * @param  int|string|null  $height
     * @return $this
     */
    public function size($width, $height = null)
    {
        $this->width = $width;
        $this->height = $height ?? $width;

        return $this;
    }

    /**
     * 设置正方形缩略图尺寸.
     *
     * @param  int  $size
     * @return $this
     */
    public function square(int $size)
    {
        return $this->size($size, $size);
    }

    /**
     * 设置弹窗标题.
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
     * 设置底部角标文本，传空字符串可隐藏角标.
     *
     * @param  string|null  $badge
     * @return $this
     */
    public function badge(?string $badge)
    {
        $this->badge = $badge;

        return $this;
    }

    /**
     * 设置是否显示下载入口.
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
     * 设置触发播放时是否自动播放.
     *
     * @param  bool  $autoplay
     * @return $this
     */
    public function autoplay(bool $autoplay = true)
    {
        $this->autoplay = $autoplay;

        return $this;
    }

    /**
     * 行内模式是否开启鼠标悬停静音预览.
     *
     * @param  bool  $enable
     * @return $this
     */
    public function hoverPreview(bool $enable = true)
    {
        $this->hoverPreview = $enable;

        return $this;
    }

    /**
     * 注册自定义播放器渲染钩子（入参为解析后的完整视频 URL 与当前组件实例）.
     *
     * @param  Closure|null  $renderer
     * @return $this
     */
    public function playerRenderer(?Closure $renderer)
    {
        $this->playerRenderer = $renderer;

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
     * 渲染视频组件 HTML.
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

        if ($this->playerRenderer) {
            return (string) ($this->playerRenderer)($url, $this);
        }

        $posterUrl = $this->resolvePosterUrl();

        if ($this->mode === 'inline') {
            return $this->renderInline($url, $posterUrl);
        }

        return $this->renderModalTrigger($url, $posterUrl);
    }

    /**
     * 解析封面图地址.
     *
     * @return string
     */
    protected function resolvePosterUrl(): string
    {
        if ($this->poster === null || trim($this->poster) === '') {
            return '';
        }

        try {
            return $this->resolveMediaUrl($this->poster);
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * 渲染弹窗模式的轻量缩略图触发按钮（全页共享单例 Modal）.
     *
     * @param  string  $url
     * @param  string  $posterUrl
     * @return string
     */
    protected function renderModalTrigger(string $url, string $posterUrl): string
    {
        $width = $this->formatCssDimension($this->width);
        $height = $this->formatCssDimension($this->height);
        $title = $this->title !== null && $this->title !== '' ? $this->title : trans('admin.video_preview');
        $badge = $this->badge === null ? trans('admin.video') : $this->badge;

        $style = "position:relative;overflow:hidden;width:{$width};height:{$height};flex:0 0 {$width};padding:0;";
        $coverHtml = $this->renderPosterElement($url, $posterUrl);
        $badgeHtml = $badge !== '' ? '<span class="small dcat-media-badge">'.e($badge).'</span>' : '';

        return '<button type="button"'
            .' class="dcat-media-thumb dcat-video-trigger"'
            .' style="'.$style.'"'
            .' data-dcat-video-trigger="1"'
            .' data-dcat-video-src="'.e($url).'"'
            .' data-dcat-video-poster="'.e($posterUrl).'"'
            .' data-dcat-video-title="'.e($title).'"'
            .' data-dcat-video-download="'.($this->download ? '1' : '0').'"'
            .' data-dcat-video-autoplay="'.($this->autoplay ? '1' : '0').'"'
            .' aria-label="'.e($title).'">'
            .$coverHtml
            .'<i class="feather icon-play dcat-video-play" aria-hidden="true"></i>'
            .$badgeHtml
            .'</button>';
    }

    /**
     * 渲染行内直播审核模式容器（懒加载 + 全局互斥 + 右上角一键放大）.
     *
     * @param  string  $url
     * @param  string  $posterUrl
     * @return string
     */
    protected function renderInline(string $url, string $posterUrl): string
    {
        $width = $this->formatCssDimension($this->width);
        $height = $this->formatCssDimension($this->height);
        $title = $this->title !== null && $this->title !== '' ? $this->title : trans('admin.video_preview');
        $playLabel = trans('admin.play');
        $expandLabel = trans('admin.expand');

        $style = "position:relative;overflow:hidden;width:{$width};height:{$height};max-width:100%;";
        $coverHtml = $this->renderPosterElement($url, $posterUrl);

        return '<div class="dcat-video-inline"'
            .' style="'.$style.'"'
            .' data-dcat-video-inline="1"'
            .' data-dcat-video-src="'.e($url).'"'
            .' data-dcat-video-poster="'.e($posterUrl).'"'
            .' data-dcat-video-title="'.e($title).'"'
            .' data-dcat-video-download="'.($this->download ? '1' : '0').'"'
            .' data-dcat-video-autoplay="'.($this->autoplay ? '1' : '0').'"'
            .' data-dcat-hover-preview="'.($this->hoverPreview ? '1' : '0').'">'
            .'<div class="dcat-video-inline-cover">'
            .$coverHtml
            .'<button type="button" class="dcat-video-inline-play" data-dcat-video-inline-play="1" aria-label="'.e($playLabel).'">'
            .'<i class="feather icon-play" aria-hidden="true"></i>'
            .'</button>'
            .'</div>'
            .'<button type="button" class="dcat-video-inline-expand" data-dcat-video-expand="1" title="'.e($expandLabel).'" aria-label="'.e($expandLabel).'">'
            .'<i class="feather icon-maximize-2" aria-hidden="true"></i>'
            .'</button>'
            .'</div>';
    }

    /**
     * 渲染封面图或首帧视频占位元素.
     *
     * @param  string  $url
     * @param  string  $posterUrl
     * @return string
     */
    protected function renderPosterElement(string $url, string $posterUrl): string
    {
        // 使用绝对定位锁死封面尺寸，避免 flex 子项固有宽高或旧 CSS 缓存导致画面溢出
        $posterStyle = 'position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block;pointer-events:none;';

        if ($posterUrl !== '') {
            return '<img class="dcat-video-poster" src="'.e($posterUrl).'" alt="" loading="lazy" style="'.$posterStyle.'" />';
        }

        // 无显式封面时附加 #t=0.1，使浏览器在 preload="metadata" 下渲染视频首帧作为缩略图
        $firstFrameUrl = str_contains($url, '#') ? $url : $url.'#t=0.1';

        return '<video class="dcat-video-poster" src="'.e($firstFrameUrl).'" preload="metadata" muted playsinline tabindex="-1" style="'.$posterStyle.'"></video>';
    }
}
