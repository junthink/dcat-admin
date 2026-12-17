<?php

namespace Dcat\Admin\Http\Actions\Menu;

use Dcat\Admin\Tree\RowAction;

class Show extends RowAction
{
    /**
     * 通用 API 不经过菜单路由，单独检查菜单更新权限。
     *
     * @param  \Dcat\Admin\Models\Administrator|null  $user  当前后台账号
     * @return bool 是否可切换菜单状态
     */
    protected function authorize($user): bool
    {
        $key = $this->getRow() ? $this->getKey() : $this->primaryKey;
        if (! $user || (! is_int($key) && ! is_string($key)) || ! preg_match('/^[1-9][0-9]*$/D', (string) $key)) {
            return false;
        }
        if ($user->isAdministrator()) {
            return true;
        }

        $request = \Illuminate\Http\Request::create(admin_base_path('auth/menu/'.$key), 'PUT');

        return $user->allPermissions()->contains(fn ($permission) => $permission->shouldPassThrough($request));
    }

    public function handle()
    {
        $key = $this->getKey();

        $menuModel = config('admin.database.menu_model');
        $menu = $menuModel::find($key);

        $menu->update(['show' => $menu->show ? 0 : 1]);

        return $this
            ->response()
            ->success(trans('admin.update_succeeded'))
            ->location('auth/menu');
    }

    public function title()
    {
        $icon = $this->getRow()->show ? 'icon-eye-off' : 'icon-eye';

        return "&nbsp;<i class='feather $icon'></i>&nbsp;";
    }
}
