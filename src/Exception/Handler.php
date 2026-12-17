<?php

namespace Dcat\Admin\Exception;

use Dcat\Admin\Contracts\ExceptionHandler;
use Dcat\Admin\Support\Helper;
use Illuminate\Http\Exceptions\HttpResponseException;

class Handler implements ExceptionHandler
{
    /**
     * 处理异常.
     *
     * @param  \Throwable  $e
     * @return array|string|void
     */
    public function handle(\Throwable $e)
    {
        if ($e instanceof HttpResponseException) {
            throw $e;
        }

        $this->report($e);

        return $this->render($e);
    }

    /**
     * 显示异常信息.
     *
     * @param  \Throwable  $exception
     * @return array|string|void
     *
     * @throws \Throwable
     */
    public function render(\Throwable $exception)
    {
        if (config('app.debug')) {
            throw $exception;
        }

        if (Helper::isAjaxRequest()) {
            return;
        }

        return '<div class="alert alert-danger">'.e(trans('admin.failed')).'</div>';
    }

    /**
     * 上报异常信息.
     *
     * @param  \Throwable  $e
     */
    public function report(\Throwable $e)
    {
        report($e);
    }
}
