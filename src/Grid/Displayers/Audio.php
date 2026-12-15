<?php

namespace Dcat\Admin\Grid\Displayers;

use Closure;
use Dcat\Admin\Widgets\Audio as AudioWidget;

/**
 * Grid 音频列展示器，渲染紧凑主题播放条并支持全局互斥与按需加载.
 */
class Audio extends AbstractDisplayer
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
        $widget = AudioWidget::make($src, (string) $server);

        if ($callback instanceof Closure) {
            $callback->call($this->row, $widget);
        }

        return $widget->render();
    }
}
