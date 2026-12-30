<?php

namespace Dcat\Admin\Tests;

use Dcat\Admin\Models\Administrator;
use Dcat\Admin\Models\AdminTablesSeeder;
use Dcat\Admin\Models\Menu;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 在临时目录生成并实际执行后台种子，检查字段隔离及恢复行为。
 */
class SeedExportSecurityTest extends TestCase
{
    private string $directory;

    /**
     * 初始化内置权限数据及独立的导出目录。
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/dcat-seed-'.bin2hex(random_bytes(8));
        mkdir($this->directory.'/seeders', 0700, true);
        $this->app->useDatabasePath($this->directory);
        $this->seed(AdminTablesSeeder::class);
    }

    /**
     * 清理本次测试导出的 PHP 文件。
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->app['files']->deleteDirectory($this->directory);
        parent::tearDown();
    }

    /**
     * 使用新类名执行实际导出，确认敏感标记未进入文件和命令输出。
     *
     * @param  bool  $users  是否附带账号资料和角色关系
     * @param  string[]  $excluded  不允许带出的合成标记
     * @return Seeder 可直接执行的种子实例
     */
    private function export(bool $users, array $excluded): Seeder
    {
        $name = 'SeedFixture'.bin2hex(random_bytes(6));
        $this->assertSame(0, Artisan::call('admin:export-seed', ['classname' => $name, '--users' => $users]));
        $file = $this->directory.'/seeders/'.$name.'.php';
        if (DIRECTORY_SEPARATOR === '/') {
            $this->assertSame(0600, fileperms($file) & 0777);
        }
        $output = Artisan::output().file_get_contents($file);
        foreach ($excluded as $value) {
            $this->assertStringNotContainsString($value, $output);
        }

        require $file;
        $class = 'Database\\Seeders\\'.$name;

        return new $class();
    }

    /**
     * 默认恢复只更新许可的表和列，保留目标库账号、设置、扩展及其历史。
     *
     * @return void
     */
    public function test_default_seed_restores_access_controls_without_environment_values(): void
    {
        DB::table('admin_settings')->insert(['slug' => 'demo', 'value' => 'setting-marker']);
        DB::table('admin_extensions')->insert(['name' => 'demo/example', 'options' => '{"value":"options-marker"}']);
        DB::table('admin_extension_histories')->insert(['name' => 'demo/example', 'detail' => 'history-marker']);
        DB::connection()->getSchemaBuilder()->table('admin_menu', static function (Blueprint $table) {
            $table->string('custom_data')->nullable();
        });
        $title = "权限\nDummyTables \"菜单\" \$example";
        DB::table('admin_menu')->where('id', 1)->update([
            'custom_data' => 'custom-marker', 'title' => $title, 'show' => 0, 'extension' => 'demo/example',
        ]);
        DB::table('admin_permission_menu')->insert(['permission_id' => 2, 'menu_id' => 3]);
        DB::table('admin_role_menu')->insert(['role_id' => 1, 'menu_id' => 3]);
        DB::table('admin_role_permissions')->insert(['role_id' => 1, 'permission_id' => 2]);
        $user = Administrator::firstOrFail();
        $user->update(['username' => 'source-account']);
        $seed = $this->export(false, [
            'setting-marker', 'options-marker', 'history-marker', 'custom-marker', 'source-account', $user->getAuthPassword(),
        ]);

        DB::table('admin_settings')->update(['value' => 'target-setting']);
        DB::table('admin_extensions')->update(['options' => '{"value":"target-options"}']);
        DB::table('admin_extension_histories')->update(['detail' => 'target-history']);
        $user->update(['name' => 'Target']);
        DB::table('admin_menu')->delete();
        DB::table('admin_permissions')->delete();
        DB::table('admin_roles')->update(['name' => 'Temporary role name']);
        DB::table('admin_permission_menu')->delete();
        DB::table('admin_role_menu')->delete();
        DB::table('admin_role_permissions')->delete();
        config(['admin.menu.cache.enable' => true, 'admin.menu.cache.store' => 'array']);
        $this->assertCount(0, (new Menu())->allNodes());
        $seed->run();
        $this->assertSame($title, (new Menu())->allNodes()->firstWhere('id', 1)->title);
        $seed->run();

        $this->assertDatabaseHas('admin_menu', ['id' => 1, 'title' => $title, 'show' => 0, 'extension' => 'demo/example', 'custom_data' => null]);
        $this->assertDatabaseHas('admin_permissions', ['id' => 2, 'slug' => 'users']);
        $this->assertDatabaseHas('admin_roles', ['id' => 1, 'name' => 'Administrator', 'slug' => 'administrator']);
        $this->assertDatabaseHas('admin_permission_menu', ['permission_id' => 2, 'menu_id' => 3]);
        $this->assertDatabaseHas('admin_role_menu', ['role_id' => 1, 'menu_id' => 3]);
        $this->assertDatabaseHas('admin_role_permissions', ['role_id' => 1, 'permission_id' => 2]);
        $this->assertDatabaseHas('admin_settings', ['value' => 'target-setting']);
        $this->assertDatabaseHas('admin_extensions', ['options' => '{"value":"target-options"}']);
        $this->assertDatabaseHas('admin_extension_histories', ['detail' => 'target-history']);
        $this->assertSame('Target', $user->fresh()->name);
        $this->assertSame($user->getAuthPassword(), $user->fresh()->getAuthPassword());
        $this->assertTrue($user->fresh()->isAdministrator());
    }

    /**
     * 可选账号恢复只迁移普通资料，排除软删除账号及其绑定并逐人重新生成密码。
     *
     * @return void
     */
    public function test_user_import_preserves_profiles_and_roles_but_replaces_credentials(): void
    {
        DB::connection()->getSchemaBuilder()->table('admin_users', static function (Blueprint $table) {
            $table->string('custom_key')->nullable();
            $table->string('google2fa_secret')->nullable();
            $table->softDeletes();
        });
        $user = Administrator::firstOrFail();
        $member = Administrator::create(['username' => 'member', 'name' => 'Member', 'password' => bcrypt('member-fixture')]);
        $deleted = Administrator::create(['username' => 'deleted-fixture', 'name' => 'Deleted', 'password' => bcrypt('unused')]);
        $deleted->roles()->attach(1);
        DB::table('admin_users')->where('id', $deleted->id)->update(['deleted_at' => now()]);
        DB::table('admin_users')->update([
            'remember_token' => 'token-marker', 'custom_key' => 'private-marker', 'google2fa_secret' => 'second-factor-marker',
        ]);
        $seed = $this->export(true, [
            $user->getAuthPassword(), $member->getAuthPassword(), 'token-marker', 'private-marker',
            'second-factor-marker', 'deleted-fixture', 'remember_token', 'google2fa_secret',
        ]);

        DB::table('admin_users')->delete();
        DB::table('admin_role_users')->delete();
        $seed->run();

        $this->assertDatabaseCount('admin_users', 2);
        $this->assertDatabaseCount('admin_role_users', 1);
        $this->assertTrue($user->fresh()->isAdministrator());
        $this->assertSame('Member', $member->fresh()->name);
        $this->assertFalse($member->fresh()->isAdministrator());
        $this->assertNull($member->fresh()->getRawOriginal('remember_token'));
        $this->assertNull($member->fresh()->custom_key);
        $this->assertNull($member->fresh()->google2fa_secret);
        $this->assertNotSame($user->getAuthPassword(), $user->fresh()->getAuthPassword());
        $this->assertFalse(Hash::check('member-fixture', $member->fresh()->getAuthPassword()));
        $this->assertNotSame($user->fresh()->getAuthPassword(), $member->fresh()->getAuthPassword());
    }

    /**
     * 目标已存在账号或孤立角色关联时拒绝整批恢复，不改变菜单或现有认证材料。
     *
     * @return void
     */
    public function test_user_import_refuses_nonempty_destination_before_modifying_any_table(): void
    {
        $user = Administrator::firstOrFail();
        $seed = $this->export(true, [$user->getAuthPassword()]);
        DB::table('admin_menu')->where('id', 1)->update(['title' => 'Keep']);

        foreach (['admin_users', 'admin_role_users'] as $table) {
            try {
                $seed->run();
                $this->fail('Expected the import to refuse an occupied destination.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('empty admin user', $exception->getMessage());
            }
            $this->assertDatabaseHas('admin_menu', ['id' => 1, 'title' => 'Keep']);
            $this->assertDatabaseCount($table, 1);
            if ($table === 'admin_users') {
                $this->assertSame($user->getAuthPassword(), $user->fresh()->getAuthPassword());
                DB::table($table)->delete();
            }
        }
    }

    /**
     * 目标表结构不兼容时，事务须撤销此前写入的权限数据。
     *
     * @return void
     */
    public function test_failed_restore_rolls_back_access_control_changes(): void
    {
        $seed = $this->export(false, []);
        DB::table('admin_menu')->where('id', 1)->update(['title' => 'Before']);
        $originalTable = config('admin.database.role_permissions_table');
        config(['admin.database.role_permissions_table' => 'missing_table_for_test']);
        try {
            $seed->run();
            $this->fail('The missing role table should prevent import.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('missing_table_for_test', $exception->getMessage());
        } finally {
            // Testbench 回滚迁移时也读取配置，不得把临时表名带到下一个用例。
            config(['admin.database.role_permissions_table' => $originalTable]);
        }
        $this->assertDatabaseHas('admin_menu', ['id' => 1, 'title' => 'Before']);
    }

    /**
     * 默认恢复保留目标用户关联，不能将已有用户从同一编号的普通角色变成管理员。
     *
     * @return void
     */
    public function test_default_import_refuses_to_reassign_bound_role_ids(): void
    {
        $seed = $this->export(false, []);
        DB::table('admin_roles')->where('id', 1)->update(['slug' => 'reader']);
        DB::table('admin_menu')->where('id', 1)->update(['title' => 'Before']);
        try {
            $seed->run();
            $this->fail('Existing role identities must be preserved.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('user-role binding', $exception->getMessage());
        }
        $this->assertDatabaseHas('admin_menu', ['id' => 1, 'title' => 'Before']);
        $this->assertDatabaseHas('admin_roles', ['id' => 1, 'slug' => 'reader']);
        $this->assertFalse(Administrator::firstOrFail()->isAdministrator());
    }

    /**
     * 默认类名沿用原命令，源和目标均走后台连接，表名由恢复环境决定。
     *
     * @return void
     */
    public function test_default_class_uses_the_admin_connection_and_destination_table_names(): void
    {
        $admin = DB::connection('testing');
        config(['database.connections.separate' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::setDefaultConnection('separate');
        try {
            $this->assertSame(0, Artisan::call('admin:export-seed'));
            $file = $this->directory.'/seeders/AdminTablesSeeder.php';
            $this->assertFileExists($file);
            $this->assertStringNotContainsString('admin_menu', file_get_contents($file));
            require $file;

            $admin->getSchemaBuilder()->rename('admin_menu', 'target_menu');
            config(['admin.database.menu_table' => 'target_menu']);
            $admin->table('target_menu')->delete();
            (new \Database\Seeders\AdminTablesSeeder())->run();
            $this->assertSame('Index', $admin->table('target_menu')->where('id', 1)->value('title'));
            $this->assertFalse(DB::connection()->getSchemaBuilder()->hasTable('target_menu'));
        } finally {
            DB::setDefaultConnection('testing');
            if ($admin->getSchemaBuilder()->hasTable('target_menu')) {
                $admin->getSchemaBuilder()->rename('target_menu', 'admin_menu');
                config(['admin.database.menu_table' => 'admin_menu']);
            }
        }
    }

    /**
     * 类名不能逃出种子目录或覆盖链接指向的文件，失败时不产生成功提示。
     *
     * @return void
     */
    public function test_invalid_class_names_and_symbolic_links_do_not_overwrite_files(): void
    {
        $outside = $this->directory.'/Outside.php';
        file_put_contents($outside, 'Keep');
        foreach (['../Outside', 'Other\\Name', 'class'] as $name) {
            $this->assertSame(1, Artisan::call('admin:export-seed', ['classname' => $name]));
            $this->assertStringNotContainsString('was created', Artisan::output());
        }
        if (DIRECTORY_SEPARATOR === '/') {
            symlink($outside, $this->directory.'/seeders/Linked.php');
            $this->assertSame(1, Artisan::call('admin:export-seed', ['classname' => 'Linked']));
        }
        $this->assertSame('Keep', file_get_contents($outside));
    }

    /**
     * 宿主自定义令牌列与普通资料重名时，应拒绝导出且保留原种子文件。
     *
     * @return void
     */
    public function test_profile_fields_used_for_authentication_are_never_exported(): void
    {
        $model = new class extends Administrator {
            /** @return string 被宿主用作登录令牌的字段 */
            public function getRememberTokenName(): string
            {
                return 'avatar';
            }
        };
        config(['admin.database.users_model' => $model::class]);
        DB::table('admin_users')->update(['avatar' => 'credential-marker']);
        $file = $this->directory.'/seeders/ExistingSeeder.php';
        file_put_contents($file, 'Keep');
        $this->assertSame(1, Artisan::call('admin:export-seed', ['classname' => 'ExistingSeeder', '--users' => true]));
        $this->assertStringNotContainsString('credential-marker', Artisan::output());
        $this->assertSame('Keep', file_get_contents($file));
    }

    /**
     * 跨环境迁移时，目标模型也不能将源库的普通资料当作长期登录令牌。
     *
     * @return void
     */
    public function test_import_refuses_profile_fields_used_as_destination_credentials(): void
    {
        DB::table('admin_users')->update(['avatar' => 'profile.png']);
        $seed = $this->export(true, []);
        DB::table('admin_role_users')->delete();
        DB::table('admin_users')->delete();
        DB::table('admin_menu')->where('id', 1)->update(['title' => 'Keep']);
        $model = new class extends Administrator {
            /** @return string 目标宿主配置的记住登录令牌列 */
            public function getRememberTokenName(): string
            {
                return 'avatar';
            }
        };
        config(['admin.database.users_model' => $model::class]);

        try {
            $seed->run();
            $this->fail('Expected the destination credential mapping to be rejected.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('credential', $exception->getMessage());
        }
        $this->assertDatabaseCount('admin_users', 0);
        $this->assertDatabaseCount('admin_role_users', 0);
        $this->assertDatabaseHas('admin_menu', ['id' => 1, 'title' => 'Keep']);
    }

    /**
     * 导入与首次重置密码使用同一个自定义密码列，重置后可通过模型认证。
     *
     * @return void
     */
    public function test_import_and_password_reset_respect_the_destination_authentication_column(): void
    {
        $seed = $this->export(true, [Administrator::firstOrFail()->getAuthPassword()]);
        DB::table('admin_role_users')->delete();
        DB::table('admin_users')->delete();
        DB::connection()->getSchemaBuilder()->table('admin_users', static function (Blueprint $table) {
            $table->renameColumn('password', 'credential');
        });
        $model = new class extends Administrator {
            /** @return string 目标库的密码列 */
            public function getAuthPasswordName(): string
            {
                return 'credential';
            }
        };
        config(['admin.database.users_model' => $model::class]);
        $seed->run();
        $user = $model::firstOrFail();
        $this->assertNotEmpty($user->getAuthPassword());
        $this->assertArrayNotHasKey('credential', $user->toArray());
        $this->artisan('admin:reset-password')
            ->expectsQuestion('Please enter a username who needs to reset his password', $user->username)
            ->expectsQuestion('Please enter a password', 'reset-fixture')
            ->expectsQuestion('Please confirm the password', 'reset-fixture')
            ->assertSuccessful();
        $this->assertTrue(Hash::check('reset-fixture', $user->fresh()->getAuthPassword()));
    }
}
