<?php

namespace Dcat\Admin\Grid\Displayers;

use Closure;
use Dcat\Admin\Widgets\MediaGallery as MediaGalleryWidget;

/**
 * Grid 图文/视频/音频混排列展示器.
 */
class MediaGallery extends AbstractDisplayer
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

        $widget = MediaGalleryWidget::make($this->value, (string) $server);

        if ($callback instanceof Closure) {
            $callback->call($this->row, $widget);
        }

        return $widget->render();
    }
}
