<?php

namespace Dcat\Admin\Widgets;

use Dcat\Admin\Widgets\Concerns\ResolvesMediaUrl;
use Illuminate\Contracts\Support\Arrayable;

/**
 * 图文、视频与音频混排网格组件.
 *
 * 自动按显式 type 或文件扩展名分流到 Widgets\Image、Widgets\Video、Widgets\Audio，
 * 在表格单元格或详情区域内统一尺寸与间距排布。
 */
class MediaGallery extends Widget
{
    use ResolvesMediaUrl;

    /**
     * 默认识别为视频的扩展名列表.
     *
     * @var array<int, string>
     */
    protected $videoExtensions = ['mp4', 'avi', 'mov', 'mkv', 'webm', 'm4v'];

    /**
     * 默认识别为音频的扩展名列表.
     *
     * @var array<int, string>
     */
    protected $audioExtensions = ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac', 'amr'];

    /**
     * 原始媒体列表（支持逗号分隔字符串、路径数组或结构化数组）.
     *
     * @var mixed
     */
    protected $items;

    /**
     * 缩略图宽度（图片与弹窗模式视频共用）.
     *
     * @var int
     */
    protected $width = 88;

    /**
     * 缩略图高度.
     *
     * @var int
     */
    protected $height = 88;

    /**
     * 网格间距（像素）.
     *
     * @var int
     */
    protected $gap = 10;

    /**
     * 视频展示模式：modal 或 inline.
     *
     * @var string
     */
    protected $videoMode = 'modal';

    /**
     * 行内视频宽度.
     *
     * @var int
     */
    protected $inlineVideoWidth = 240;

    /**
     * 行内视频高度.
     *
     * @var int
     */
    protected $inlineVideoHeight = 180;

    /**
     * 是否开启下载链接.
     *
     * @var bool
     */
    protected $download = true;

    /**
     * 音频播放条宽度.
     *
     * @var int|string
     */
    protected $audioWidth = 240;

    /**
     * 为空时的占位 HTML.
     *
     * @var string
     */
    protected $emptyHtml = '';

    /**
     * @param  mixed  $items
     * @param  string  $server
     */
    public function __construct($items = [], string $server = '')
    {
        $this->items($items);
        $this->server($server);
    }

    /**
     * 设置媒体列表.
     *
     * @param  mixed  $items
     * @return $this
     */
    public function items($items)
    {
        $this->items = $items;

        return $this;
    }

    /**
     * 设置缩略图尺寸.
     *
     * @param  int  $width
     * @param  int|null  $height
     * @return $this
     */
    public function size(int $width, ?int $height = null)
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
    public function square(int $size = 88)
    {
        return $this->size($size, $size);
    }

    /**
     * 设置网格项间距（px）.
     *
     * @param  int  $gap
     * @return $this
     */
    public function gap(int $gap = 10)
    {
        $this->gap = max(0, $gap);

        return $this;
    }

    /**
     * 切换视频为行内直接播放模式（适用于审核场景混排）.
     *
     * @param  int  $width
     * @param  int  $height
     * @return $this
     */
    public function inlineVideo(int $width = 240, int $height = 180)
    {
        $this->videoMode = 'inline';
        $this->inlineVideoWidth = $width;
        $this->inlineVideoHeight = $height;

        return $this;
    }

    /**
     * 设置是否显示下载链接.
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
     * 设置音频播放条宽度.
     *
     * @param  int|string  $width
     * @return $this
     */
    public function audioWidth($width)
    {
        $this->audioWidth = $width;

        return $this;
    }

    /**
     * 自定义视频扩展名集合.
     *
     * @param  array<int, string>  $extensions
     * @return $this
     */
    public function videoExtensions(array $extensions)
    {
        $this->videoExtensions = array_map('strtolower', $extensions);

        return $this;
    }

    /**
     * 自定义音频扩展名集合.
     *
     * @param  array<int, string>  $extensions
     * @return $this
     */
    public function audioExtensions(array $extensions)
    {
        $this->audioExtensions = array_map('strtolower', $extensions);

        return $this;
    }

    /**
     * 设置为空时的占位 HTML.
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
     * 渲染混排媒体网格 HTML.
     *
     * @return string
     */
    public function html()
    {
        $normalized = $this->normalizeItems();
        if ($normalized === []) {
            return $this->emptyHtml;
        }

        $visualHtml = [];
        $audioHtml = [];

        foreach ($normalized as $item) {
            $type = $item['type'];
            $url = $item['url'];

            if ($type === 'video') {
                $video = Video::make($url, $this->server)
                    ->disk($this->disk)
                    ->urlResolver($this->urlResolver)
                    ->poster($item['poster'])
                    ->title($item['title'])
                    ->download($this->download);

                if ($this->videoMode === 'inline') {
                    $video->inline($this->inlineVideoWidth, $this->inlineVideoHeight);
                } else {
                    $video->size($this->width, $this->height);
                }

                $rendered = $video->render();
                if ($rendered !== '') {
                    $visualHtml[] = $rendered;
                }
                continue;
            }

            if ($type === 'audio') {
                $audio = Audio::make($url, $this->server)
                    ->disk($this->disk)
                    ->urlResolver($this->urlResolver)
                    ->title($item['title'])
                    ->duration($item['duration'])
                    ->width($this->audioWidth)
                    ->download($this->download);

                $rendered = $audio->render();
                if ($rendered !== '') {
                    $audioHtml[] = $rendered;
                }
                continue;
            }

            $image = Image::make($url, $this->server, $this->width, $this->height)
                ->disk($this->disk)
                ->urlResolver($this->urlResolver)
                ->fit('cover')
                ->bordered(true)
                ->rounded(true);

            if ($item['title'] !== null) {
                $image->alt($item['title']);
            }

            $rendered = $image->render();
            if ($rendered !== '') {
                $visualHtml[] = $rendered;
            }
        }

        if ($visualHtml === [] && $audioHtml === []) {
            return $this->emptyHtml;
        }

        $blocks = [];
        if ($visualHtml !== []) {
            $blocks[] = '<div class="dcat-media-gallery" style="gap:'.$this->gap.'px;">'.implode('', $visualHtml).'</div>';
        }
        if ($audioHtml !== []) {
            $blocks[] = '<div class="dcat-media-audio-list" style="gap:'.$this->gap.'px;">'.implode('', $audioHtml).'</div>';
        }

        if (count($blocks) === 1) {
            return $blocks[0];
        }

        return '<div class="dcat-media-stack" style="gap:'.$this->gap.'px;">'.implode('', $blocks).'</div>';
    }

    /**
     * 将多种输入格式统一解析为标准条目数组.
     *
     * @return array<int, array{type: string, url: string, poster: ?string, title: ?string, duration: mixed}>
     */
    protected function normalizeItems(): array
    {
        $raw = $this->items;
        if ($raw instanceof Arrayable) {
            $raw = $raw->toArray();
        }

        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        if (! is_array($raw)) {
            return [];
        }

        $result = [];
        foreach ($raw as $entry) {
            if (is_string($entry)) {
                $url = trim($entry);
                if ($url === '') {
                    continue;
                }
                $result[] = [
                    'type'     => $this->detectType($url),
                    'url'      => $url,
                    'poster'   => null,
                    'title'    => null,
                    'duration' => null,
                ];
                continue;
            }

            if (is_array($entry)) {
                $url = trim((string) ($entry['url'] ?? $entry['src'] ?? $entry['file'] ?? $entry['path'] ?? ''));
                if ($url === '') {
                    continue;
                }
                $explicitType = strtolower(trim((string) ($entry['type'] ?? '')));
                $type = in_array($explicitType, ['image', 'video', 'audio'], true)
                    ? $explicitType
                    : $this->detectType($url);

                $result[] = [
                    'type'     => $type,
                    'url'      => $url,
                    'poster'   => isset($entry['poster']) ? (string) $entry['poster'] : (isset($entry['cover']) ? (string) $entry['cover'] : null),
                    'title'    => isset($entry['title']) ? (string) $entry['title'] : (isset($entry['name']) ? (string) $entry['name'] : null),
                    'duration' => $entry['duration'] ?? null,
                ];
            }
        }

        return $result;
    }

    /**
     * 按路径扩展名推断媒体类型.
     *
     * @param  string  $path
     * @return string
     */
    protected function detectType(string $path): string
    {
        $extension = strtolower(pathinfo((string) parse_url($path, PHP_URL_PATH), PATHINFO_EXTENSION));

        if (in_array($extension, $this->videoExtensions, true)) {
            return 'video';
        }

        if (in_array($extension, $this->audioExtensions, true)) {
            return 'audio';
        }

        return 'image';
    }
}
