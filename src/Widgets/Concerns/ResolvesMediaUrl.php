<?php

namespace Dcat\Admin\Widgets\Concerns;

use Closure;
use Illuminate\Support\Facades\Storage;

/**
 * 媒体组件公共 URL 解析与尺寸格式化能力.
 */
trait ResolvesMediaUrl
{
    /**
     * 媒体资源域名前缀.
     *
     * @var string
     */
    protected $server = '';

    /**
     * Storage 磁盘名称，为空时回退 admin.upload.disk.
     *
     * @var string|null
     */
    protected $disk;

    /**
     * 自定义 URL 解析回调（适用于私有桶签名等场景）.
     *
     * @var Closure|null
     */
    protected $urlResolver;

    /**
     * 设置媒体资源域名前缀.
     *
     * @param  string|null  $server
     * @return $this
     */
    public function server(?string $server)
    {
        $this->server = (string) $server;

        return $this;
    }

    /**
     * 指定 Storage 磁盘名称.
     *
     * @param  string|null  $disk
     * @return $this
     */
    public function disk(?string $disk)
    {
        $this->disk = $disk;

        return $this;
    }

    /**
     * 设置自定义 URL 解析器.
     *
     * @param  Closure|null  $resolver
     * @return $this
     */
    public function urlResolver(?Closure $resolver)
    {
        $this->urlResolver = $resolver;

        return $this;
    }

    /**
     * 将存储路径解析为完整可访问 URL.
     *
     * @param  string  $path
     * @return string
     */
    protected function resolveMediaUrl(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '';
        }

        if ($this->urlResolver) {
            return (string) ($this->urlResolver)($path);
        }

        if ($this->isAbsoluteMediaUrl($path)) {
            return $path;
        }

        if ($this->server !== '') {
            return rtrim($this->server, '/').'/'.ltrim($path, '/');
        }

        $disk = $this->disk ?: config('admin.upload.disk');
        if ($disk) {
            return Storage::disk($disk)->url($path);
        }

        return $path;
    }

    /**
     * 判断路径是否已是完整 URL、协议相对地址或 data URI.
     *
     * @param  string  $path
     * @return bool
     */
    protected function isAbsoluteMediaUrl(string $path): bool
    {
        return url()->isValidUrl($path)
            || str_starts_with($path, '//')
            || str_starts_with($path, 'data:');
    }

    /**
     * 将像素数值或 CSS 长度字符串规范化为样式值（支持 auto、百分比等）.
     *
     * @param  int|float|string|null  $value
     * @return string
     */
    protected function formatCssDimension($value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return $value.'px';
        }

        return trim((string) $value);
    }
}
