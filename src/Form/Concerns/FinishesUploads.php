<?php

namespace Dcat\Admin\Form\Concerns;

trait FinishesUploads
{
    protected array $uploadCallbacks = [];

    /**
     * 登记本次写入成功后的文件清理操作。
     *
     * @param  \Closure  $callback  清理回调
     * @return void
     */
    public function afterUploadSave(\Closure $callback): void
    {
        $this->uploadCallbacks[] = $callback;
    }

    /**
     * 存储成功后释放上传登记并清理被替换的文件。
     *
     * @return void
     */
    public function finishUploads(): void
    {
        $callbacks = $this->uploadCallbacks;
        $this->uploadCallbacks = [];
        foreach ($callbacks as $callback) {
            $callback();
        }
    }
}
