<?php

namespace Tests\Browser\Cases;

use Dcat\Admin\Admin;
use Laravel\Dusk\Browser;
use Tests\TestCase;

/**
 * 首页功能测试.
 *
 * @group index
 */
class IndexTest extends TestCase
{
    public function testIndex()
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(admin_base_path('/'))
                ->pause(200)
                ->assertSeeText('Administrator')
                ->assertSeeText('Dashboard')
                ->assertSeeText('Description...')
                ->assertSeeText('New Users')
                ->assertSeeText('New Devices')
                ->assertSeeText('Tickets')
                ->assertSeeText(__('admin.documentation'))
                ->assertSeeText(__('admin.extensions'))
                ->assertSeeText(__('admin.demo'))
                ->assertSeeText('GITHUB');
        });
    }

    /**
     * 点击菜单组后核对子菜单，避免误点带有相同文案的站点标志。
     *
     * @return void
     */
    public function testClickMenu()
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(admin_base_path('/'))
                ->within('.main-menu-content', function (Browser $browser) {
                    $browser->waitFor('.has-treeview > a.nav-link')
                        ->clickLink($this->translateMenuTitle('Admin'), '.has-treeview > a.nav-link')
                        ->waitForText($this->translateMenuTitle('Users'))
                        ->assertSeeText($this->translateMenuTitle('Users'));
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
}
