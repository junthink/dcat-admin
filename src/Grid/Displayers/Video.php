<?php

namespace Dcat\Admin\Grid\Displayers;

use Closure;
use Dcat\Admin\Widgets\Video as VideoWidget;

/**
 * Grid 视频列展示器，默认缩略图 + 单例弹窗模式，支持通过回调切换行内审核模式等配置.
 */
class Video extends AbstractDisplayer
{
    /**
     * @param  string|Closure  $server
     * @param  Closure|null  $callback
     * @return string
     */
    public function display($server = '', ?Closure $callback = null)
    {
        if ($server instanceof Closure) {
            $callback = $server;
            $server = '';
        }

        $src = is_scalar($this->value) ? (string) $this->value : null;
        $widget = VideoWidget::make($src, (string) $server);

        if ($callback instanceof Closure) {
            $callback->call($this->row, $widget);
        }

        return $widget->render();
    }
}
