<?php

namespace Tests\Browser\Cases;

use Dcat\Admin\Admin;
use Laravel\Dusk\Browser;
use Tests\TestCase;

/**
 * 鉴权登陆功能测试.
 *
 * @group auth
 */
class AuthTest extends TestCase
{
    protected $login = false;

    public function testLoginPage()
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(admin_base_path('auth/login'))
                ->assertSeeText(__('admin.login'));
        });
    }

    public function testVisitWithoutLogin()
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(admin_base_path('/'))
                ->assertPathIs(admin_base_path('auth/login'))
                ->assertGuest('admin');
        });
    }

    /**
     * 使用测试库初始化时的凭据登录并核对首页及菜单。
     *
     * @return void
     */
    public function testLogin()
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(admin_base_path('auth/login'))
                ->assertPathIs(admin_base_path('auth/login'))
                ->assertSeeText(__('admin.login'))
                ->type('username', config('admin.auth.initial_username', 'admin'))
                ->type('password', config('admin.auth.initial_password'))
                ->press(__('admin.login'))
                ->waitForLocation(admin_base_path('/'), 3)
                ->assertPathIs(admin_base_path('/'))
                ->assertSeeText('Administrator')
                ->assertSeeText('Dashboard')
                ->assertSeeText('Description...')
                ->assertSeeText('New Users')
                ->assertSeeText('New Devices')
                ->assertSeeText('Tickets')
                ->assertSeeText((__('admin.documentation')))
                ->assertSeeText((__('admin.extensions')))
                ->assertSeeText((__('admin.demo')))
                ->assertSeeText('GITHUB');

            $browser->within('.main-menu-content', function (Browser $browser) {
                $browser->assertSeeText($this->translateMenuTitle('Admin'));
            });
        });
    }

    /**
     * 翻译菜单标题.
     *
     * @param $title
     * @return string
     */
    protected function translateMenuTitle($title)
    {
        return Admin::menu()->translate($title);
    }

    /**
     * 通过导航栏实际提交携带 CSRF 令牌的退出表单，并确认会话失效。
     *
     * @return void
     */
    public function testLogout()
    {
        $this->browse(function (Browser $browser) {
            $logout = 'form[action$="/auth/logout"][method="POST"]';
            $browser->loginAs($this->getUser(), 'admin')
                ->visit(admin_base_path('/'))
                ->click('.dropdown-user-link')
                ->waitFor($logout.' button[type="submit"]')
                ->assertPresent($logout.' input[name="_token"]')
                ->click($logout.' button[type="submit"]')
                ->waitForLocation(admin_base_path('auth/login'))
                ->assertPathIs(admin_base_path('auth/login'))
                ->assertGuest('admin');
        });
    }
}
