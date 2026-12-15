<?php

namespace Dcat\Admin\Widgets;

use Dcat\Admin\Widgets\Concerns\ResolvesMediaUrl;
use Illuminate\Contracts\Support\Arrayable;
use Throwable;

/**
 * 统一图片展示组件.
 *
 * 支持单图/多图、等比缩放（contain）与定尺寸裁切（cover）、自定义 URL 解析（如私有桶签名）
 * 以及原生大图灯箱预览（data-action="preview-img"）。
 */
class Image extends Widget
{
    use ResolvesMediaUrl;

    /**
     * 图片路径或路径数组.
     *
     * @var mixed
     */
    protected $value;

    /**
     * 宽度（像素整数或 CSS 尺寸如 auto）.
     *
     * @var int|string
     */
    protected $width = 200;

    /**
     * 高度（像素整数或 CSS 尺寸如 auto）.
     *
     * @var int|string
     */
    protected $height = 200;

    /**
     * 缩放模式：contain（max-width/max-height 等比缩放）或 cover（定尺寸裁切）.
     *
     * @var string
     */
    protected $fit = 'contain';

    /**
     * 是否显示边框.
     *
     * @var bool
     */
    protected $bordered = true;

    /**
     * 是否圆角.
     *
     * @var bool
     */
    protected $rounded = true;

    /**
     * 是否启用点击大图预览.
     *
     * @var bool
     */
    protected $preview = true;

    /**
     * 多图网格间距（像素），设置后使用 flex-wrap 容器排版.
     *
     * @var int|null
     */
    protected $gap;

    /**
     * 图片 alt 文本.
     *
     * @var string
     */
    protected $alt = '';

    /**
     * 无图片时的占位 HTML.
     *
     * @var string
     */
    protected $emptyHtml = '';

    /**
     * 自定义解析异常时的降级 HTML.
     *
     * @var string|null
     */
    protected $fallbackHtml;

    /**
     * @param  mixed  $value
     * @param  string  $server
     * @param  int|string  $width
     * @param  int|string  $height
     */
    public function __construct($value = null, string $server = '', $width = 200, $height = 200)
    {
        $this->value($value);
        $this->server($server);
        $this->size($width, $height);
    }

    /**
     * 设置图片路径或数组.
     *
     * @param  mixed  $value
     * @return $this
     */
    public function value($value)
    {
        $this->value = $value;

        return $this;
    }

    /**
     * 设置展示宽高.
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
     * 设置正方形展示尺寸.
     *
     * @param  int  $size
     * @return $this
     */
    public function square(int $size)
    {
        return $this->size($size, $size);
    }

    /**
     * 设置缩放适配模式（contain 或 cover）.
     *
     * @param  string  $mode
     * @return $this
     */
    public function fit(string $mode)
    {
        $this->fit = $mode === 'cover' ? 'cover' : 'contain';

        return $this;
    }

    /**
     * 封面模式快捷配置：定尺寸裁切（cover），适合直播封面、卡片缩略图.
     *
     * @param  int  $width
     * @param  int|null  $height
     * @param  bool  $bordered
     * @return $this
     */
    public function cover(int $width = 170, ?int $height = null, bool $bordered = false)
    {
        return $this->size($width, $height ?? $width)
            ->fit('cover')
            ->bordered($bordered);
    }

    /**
     * 设置是否显示边框.
     *
     * @param  bool  $bordered
     * @return $this
     */
    public function bordered(bool $bordered = true)
    {
        $this->bordered = $bordered;

        return $this;
    }

    /**
     * 设置是否圆角.
     *
     * @param  bool  $rounded
     * @return $this
     */
    public function rounded(bool $rounded = true)
    {
        $this->rounded = $rounded;

        return $this;
    }

    /**
     * 设置是否开启点击大图灯箱预览.
     *
     * @param  bool  $preview
     * @return $this
     */
    public function preview(bool $preview = true)
    {
        $this->preview = $preview;

        return $this;
    }

    /**
     * 设置多图网格间距（单位 px）.
     *
     * @param  int  $gap
     * @return $this
     */
    public function gap(int $gap = 8)
    {
        $this->gap = max(0, $gap);

        return $this;
    }

    /**
     * 设置图片 alt 属性.
     *
     * @param  string  $alt
     * @return $this
     */
    public function alt(string $alt)
    {
        $this->alt = $alt;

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
     * 设置 URL 解析失败时的兜底 HTML.
     *
     * @param  string  $html
     * @return $this
     */
    public function fallback(string $html)
    {
        $this->fallbackHtml = $html;

        return $this;
    }

    /**
     * 渲染图片 HTML.
     *
     * @return string
     */
    public function html()
    {
        $paths = $this->normalizePaths();
        if ($paths === []) {
            return $this->emptyHtml;
        }

        $items = [];
        foreach ($paths as $path) {
            try {
                $src = $this->resolveMediaUrl($path);
            } catch (Throwable) {
                $items[] = $this->fallbackHtml ?? '<span class="text-danger">'.e(trans('admin.media_load_failed')).'</span>';
                continue;
            }

            if ($src === '') {
                continue;
            }

            $items[] = $this->renderSingleImage($src);
        }

        if ($items === []) {
            return $this->emptyHtml;
        }

        if ($this->gap !== null || (count($items) > 1 && $this->fit === 'cover')) {
            $gap = $this->gap ?? 8;

            return '<div class="dcat-media-gallery" style="gap:'.$gap.'px;">'.implode('', $items).'</div>';
        }

        return implode('&nbsp;', $items);
    }

    /**
     * 将单值、数组或集合统一转为非空字符串路径数组.
     *
     * @return array<int, string>
     */
    protected function normalizePaths(): array
    {
        $value = $this->value;
        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        }

        if ($value === null || $value === '') {
            return [];
        }

        $paths = [];
        foreach ((array) $value as $item) {
            $path = trim((string) $item);
            if ($path !== '') {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * 渲染单张图片节点.
     *
     * @param  string  $src
     * @return string
     */
    protected function renderSingleImage(string $src): string
    {
        $width = $this->formatCssDimension($this->width);
        $height = $this->formatCssDimension($this->height);
        $action = $this->preview ? ' data-action="preview-img"' : '';
        $safeSrc = e($src);
        $safeAlt = e($this->alt);

        if ($this->fit === 'cover') {
            $boxStyles = ['position:relative', 'overflow:hidden', 'display:inline-flex'];
            if ($width !== '') {
                $boxStyles[] = "width:{$width}";
                $boxStyles[] = "flex:0 0 {$width}";
            }
            if ($height !== '') {
                $boxStyles[] = "height:{$height}";
            }

            $boxClasses = ['dcat-media-thumb', 'dcat-media-image'];
            if (! $this->bordered) {
                $boxClasses[] = 'is-borderless';
            }
            if (! $this->rounded) {
                $boxClasses[] = 'is-square';
            }

            $imgClass = $this->preview ? 'dcat-media-thumb-img is-clickable' : 'dcat-media-thumb-img';
            $imgStyle = 'display:block;width:100%;height:100%;object-fit:cover;'.($this->preview ? 'cursor:pointer;' : '');

            return '<span class="'.implode(' ', $boxClasses).'" style="'.implode(';', $boxStyles).'">'
                .'<img'.$action.' src="'.$safeSrc.'" alt="'.$safeAlt.'" loading="lazy" class="'.$imgClass.'" style="'.$imgStyle.'" />'
                .'</span>';
        }

        // contain 模式沿用 Dcat 原生 max-width/max-height 等比缩放表现
        $styles = [];
        if ($width !== '' && $width !== 'auto') {
            $styles[] = "max-width:{$width}";
        }
        if ($height !== '' && $height !== 'auto') {
            $styles[] = "max-height:{$height}";
        }
        if ($this->preview) {
            $styles[] = 'cursor:pointer';
        }

        $classes = ['img'];
        if ($this->bordered) {
            $classes[] = 'img-thumbnail';
        }
        if (! $this->rounded) {
            $classes[] = 'rounded-0';
        }

        return '<img'.$action.' src="'.$safeSrc.'" alt="'.$safeAlt.'" loading="lazy" style="'.implode(';', $styles).'" class="'.implode(' ', $classes).'" />';
    }
}
