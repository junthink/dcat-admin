<?php

namespace Tests\Browser\Pages;

use Laravel\Dusk\Browser;
use Tests\Browser\Components\Form\MenuCreationForm;

class MenuPage extends Page
{
    /**
     * Get the URL for the page.
     *
     * @return string
     */
    public function url()
    {
        return admin_base_path('auth/menu');
    }

    /**
     * Assert that the browser is on the page.
     *
     * @param  \Laravel\Dusk\Browser  $browser
     * @return void
     */
    public function assert(Browser $browser)
    {
        $browser->assertSeeText(__('admin.expand'))
            ->assertSeeText(__('admin.collapse'))
            ->assertSeeText(__('admin.save'))
            ->assertSeeText(__('admin.new'))
            ->whenAvailable('@tree', function (Browser $browser) {
                $browser->assertSeeText('Menu')
                    ->assertSeeText('Index')
                    ->assertSeeText('Admin')
                    ->assertSeeText('Users')
                    ->assertSeeText('Roles')
                    ->assertSeeText('Permission')
                    ->assertSeeText('Menu');
            }, 1)
            ->within('@form', function (Browser $browser) {
                $browser->assertSeeText(__('admin.parent_id'))
                    ->assertSeeText(__('admin.title'))
                    ->assertSeeText(__('admin.icon'))
                    ->assertSeeText(__('admin.uri'))
                    ->assertSeeText(__('admin.roles'))
                    ->assertSeeText(__('admin.permission'))
                    ->assertSeeText(__('admin.selectall'))
                    ->assertSeeText(__('admin.expand'))
                    //->assertSelected('parent_id', 0)
                    ->hasInput('title')
                    ->hasInput('icon')
                    ->hasInput('uri')
                    ->assertButtonEnabled(__('admin.submit'))
                    ->assertButtonEnabled(__('admin.reset'));
            });
    }

    /**
     * 提交新菜单，交给页面级用例检查成功提示和刷新后的菜单树。
     *
     * @param  Browser  $browser  当前浏览器
     * @param  array  $input  菜单及其角色、权限字段
     * @return Browser 当前页面
     */
    public function newMenu(Browser $browser, array $input)
    {
        return $browser->within(new MenuCreationForm(), function (Browser $browser) use ($input) {
            $browser->fill($input);

            // 导航刷新会销毁原按钮，等待按钮重新可用可能错过成功提示。
            $browser->press(__('admin.submit'));
        });
    }

    /**
     * 定位页面业务表单，排除导航栏的退出表单。
     *
     * @return array<string, string> 页面元素选择器
     */
    public function elements()
    {
        return [
            '@tree' => '.dd',
            '@form' => 'form.form-horizontal[method="POST"]',
        ];
    }
}
