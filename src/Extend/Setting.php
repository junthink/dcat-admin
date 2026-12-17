<?php

namespace Dcat\Admin\Extend;

use Dcat\Admin\Admin;
use Dcat\Admin\Contracts\LazyRenderable;
use Dcat\Admin\Traits\LazyWidget;
use Dcat\Admin\Widgets\Form;

abstract class Setting extends Form implements LazyRenderable
{
    use LazyWidget;
    use \Dcat\Admin\Traits\RequiresAdministrator;

    /**
     * @var ServiceProvider
     */
    protected $extension;

    public function __construct(?ServiceProvider $extension = null)
    {
        parent::__construct();

        $this->initExtension($extension);
    }

    protected function initExtension(?ServiceProvider $extension)
    {
        if ($extension) {
            $this->extension = $extension;

            $this->payload(['_extension_' => $extension->getName()]);
        }
    }

    /**
     * 处理请求.
     *
     * @param  array  $input
     * @return \Dcat\Admin\Http\JsonResponse
     */
    public function handle(array $input)
    {
        $this->extension()->config($this->formatInput($input));

        return $this->response()->success(trans('admin.save_succeeded'))->refresh();
    }

    /**
     * 格式化配置信息.
     *
     * @param  array  $input
     * @return array
     */
    protected function formatInput(array $input)
    {
        return $input;
    }

    /**
     * 表单字段定义.
     *
     * @return void
     */
    abstract public function form();

    /**
     * 弹窗标题.
     *
     * @return string
     */
    public function title()
    {
        return '';
    }

    /**
     * 翻译.
     *
     * @param  string  $key
     * @param  array  $replace
     * @param  null  $locale
     * @return array|string|null
     */
    protected function trans($key, $replace = [], $locale = null)
    {
        return $this->extension()->trans($key, $replace, $locale);
    }

    /**
     * 填充表单数据.
     *
     * @return array
     */
    public function default()
    {
        return $this->extension()->config() ?: [];
    }

    /**
     * 通过已注册的服务提供者核实设置表单与扩展的对应关系。
     *
     * @return ServiceProvider 当前设置表单所属扩展
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 扩展与表单不匹配
     */
    public function extension()
    {
        if ($this->extension) {
            return $this->extension;
        }

        $name = $this->payload['_extension_'] ?? null;
        $extension = is_string($name) && $name !== '' ? Admin::extension()->get($name) : null;
        abort_unless($extension && is_callable([$extension, 'settingForm'])
            && $extension->settingForm() instanceof static, 403);

        return $this->extension = $extension;
    }
}
