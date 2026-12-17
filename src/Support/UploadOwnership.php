<?php

namespace Dcat\Admin\Support;

use Dcat\Admin\Admin;
use Illuminate\Support\Facades\Cache;

class UploadOwnership
{
    protected static function owner(): string
    {
        $user = Admin::user();
        $session = request()->hasSession() ? request()->session()->getId() : '';
        abort_unless($user || $session !== '', 403, 'Upload ownership requires an authenticated user or session.');

        return hash('sha256', Admin::app()->getName().'|'.($user ? 'user:'.$user->getAuthIdentifier() : 'session:'.$session));
    }

    protected static function key(string $disk, string $path): string
    {
        return 'dcat-upload-owner:'.hash('sha256', $disk.'|'.$path);
    }

    /**
     * 登记待绑定文件，限定上传者和字段。
     *
     * @param  string  $disk  存储盘
     * @param  string  $path  相对路径
     * @param  string|null  $scope  上传字段标识
     * @return void
     */
    public static function record(string $disk, string $path, ?string $scope = null): void
    {
        Cache::store(config('admin.upload.registry_store'))->put(static::key($disk, $path),
            [static::owner(), $scope], (int) config('admin.upload.ownership_ttl', 86400));
    }

    /**
     * 核对上传登记，删除时允许仅检查上传者。
     *
     * @param  string  $disk  存储盘
     * @param  string  $path  相对路径
     * @param  string|null  $scope  保存时指定的字段标识
     * @return bool 是否持有有效登记
     */
    public static function owns(string $disk, string $path, ?string $scope = null): bool
    {
        $record = Cache::store(config('admin.upload.registry_store'))->get(static::key($disk, $path));

        return is_array($record) && $record[0] === static::owner() && ($scope === null || $record[1] === $scope);
    }

    public static function forget(string $disk, string $path): void
    {
        Cache::store(config('admin.upload.registry_store'))->forget(static::key($disk, $path));
    }
}
