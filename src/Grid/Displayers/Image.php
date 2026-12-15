<?php

namespace Dcat\Admin\Grid\Displayers;

use Closure;
use Dcat\Admin\Widgets\Image as ImageWidget;

/**
 * Grid 图片列展示器，内部委托给 Widgets\Image.
 */
class Image extends AbstractDisplayer
{
    /**
     * 渲染图片列，保持原有 ($server, $width, $height) 签名完全兼容，同时支持传入 Closure 配置.
     *
     * @param  string|Closure  $server
     * @param  int|string|Closure  $width
     * @param  int|string|Closure  $height
     * @param  Closure|null  $callback
     * @return string
     */
    public function display($server = '', $width = 200, $height = 200, ?Closure $callback = null)
    {
        if ($server instanceof Closure) {
            $callback = $server;
            $server = '';
        } elseif ($width instanceof Closure) {
            $callback = $width;
            $width = 200;
            $height = 200;
        } elseif ($height instanceof Closure) {
            $callback = $height;
            $height = $width;
        }

        $widget = ImageWidget::make($this->value, (string) $server, $width, $height);

        if ($callback instanceof Closure) {
            $callback->call($this->row, $widget);
        }

        return $widget->render();
    }
}
