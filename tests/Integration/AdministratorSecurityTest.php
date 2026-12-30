<?php

namespace Dcat\Admin\Tests;

use Dcat\Admin\Models\Administrator;
use Dcat\Admin\Models\AdminTablesSeeder;
use Dcat\Admin\Traits\HasPermissions;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * 检查管理员安装、认证字段输出及保存资料时的兼容性。
 */
class AdministratorSecurityTest extends TestCase
{
    private string $directory;

    /**
     * 隔离安装脚手架和迁移目录，避免写入 Testbench 自带的应用。
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/dcat-install-'.bin2hex(random_bytes(8));
        mkdir($this->directory.'/migrations', 0700, true);
        $this->app->useDatabasePath($this->directory);
        config(['admin.directory' => $this->directory.'/Admin']);
    }

    /**
     * 删除本次测试生成的后台目录。
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->app['files']->deleteDirectory($this->directory);
        parent::tearDown();
    }

    /**
     * 配置的初始密码只用于认证，重复安装时不重置账号或角色。
     *
     * @return void
     */
    public function test_install_keeps_configured_credentials_private_and_is_repeatable(): void
    {
        $password = bin2hex(random_bytes(16));
        config(['admin.auth.initial_username' => 'install-user', 'admin.auth.initial_password' => $password]);

        $this->assertSame(0, Artisan::call('admin:install', ['--no-interaction' => true]));
        $output = Artisan::output();
        $this->assertStringNotContainsString($password, $output);
        $this->assertStringNotContainsString('admin:reset-password', $output);
        $this->assertFileExists($this->directory.'/Admin/routes.php');
        $user = Administrator::firstOrFail();
        $this->assertTrue($user->isAdministrator());
        $this->assertSame('install-user', $user->username);
        $this->assertTrue(Hash::check($password, $user->getAuthPassword()));

        $user->update(['username' => 'renamed-admin']);
        config(['admin.auth.initial_password' => 'unused-on-repeat']);
        $this->assertSame(0, Artisan::call('admin:install', ['--no-interaction' => true]));
        $this->assertSame(1, Administrator::count());
        $this->assertSame('renamed-admin', $user->fresh()->username);
        $this->assertSame($user->getAuthPassword(), $user->fresh()->getAuthPassword());
        $this->assertTrue($user->fresh()->isAdministrator());
    }

    /**
     * 无预设密码时保留随机初始化，只提示使用现有重置命令。
     *
     * @return void
     */
    public function test_random_password_is_never_printed_or_written_back_to_config(): void
    {
        config(['admin.auth.initial_password' => null]);
        $generated = bin2hex(random_bytes(16));
        Str::createRandomStringsUsing(static fn ($length) => substr($generated, 0, $length));
        try {
            $this->assertSame(0, Artisan::call('admin:install', ['--no-interaction' => true]));
        } finally {
            Str::createRandomStringsNormally();
        }
        $output = Artisan::output();
        $this->assertStringContainsString('admin:reset-password', $output);
        $this->assertStringNotContainsString($generated, $output);
        $this->assertNull(config('admin.auth.initial_password'));
        $user = Administrator::firstOrFail();
        $this->assertTrue($user->isAdministrator());
        $this->assertTrue(Hash::check($generated, $user->getAuthPassword()));

        $this->artisan('admin:reset-password')
            ->expectsQuestion('Please enter a username who needs to reset his password', 'admin')
            ->expectsQuestion('Please enter a password', 'new-local-credential')
            ->expectsQuestion('Please confirm the password', 'new-local-credential')
            ->assertSuccessful();
        $this->postJson('/admin/auth/login', [
            'username' => 'admin', 'password' => 'new-local-credential',
        ])->assertOk()->assertJsonPath('status', true);
        $this->assertAuthenticatedAs($user, 'admin');
    }

    /**
     * 宿主自定义认证列时，首次初始化也应使用该列，不能只在重置密码时生效。
     *
     * @return void
     */
    public function test_install_uses_the_configured_authentication_column(): void
    {
        DB::connection()->getSchemaBuilder()->table('admin_users', static function (Blueprint $table) {
            $table->renameColumn('password', 'credential');
        });
        $model = new class extends Administrator {
            /** @return string 宿主配置的密码列 */
            public function getAuthPasswordName(): string
            {
                return 'credential';
            }
        };
        config(['admin.database.users_model' => $model::class, 'admin.auth.initial_password' => 'configured-fixture']);

        $this->assertSame(0, Artisan::call('admin:install', ['--no-interaction' => true]));
        $this->assertStringNotContainsString('configured-fixture', Artisan::output());
        $user = $model::firstOrFail();
        $this->assertTrue($user->isAdministrator());
        $this->assertTrue(Hash::check('configured-fixture', $user->getAuthPassword()));
        $this->assertArrayNotHasKey('credential', $user->toArray());
    }

    /**
     * 首次登录前的密码重置需要明确输入，纯数字账号也必须精确匹配。
     *
     * @return void
     */
    public function test_reset_requires_interactive_input_and_matches_the_exact_username(): void
    {
        $original = bcrypt('previous-fixture');
        foreach (['1', '01'] as $username) {
            Administrator::create(['username' => $username, 'name' => 'Member', 'password' => $original]);
        }

        $this->assertSame(1, Artisan::call('admin:reset-password', ['--no-interaction' => true]));
        $this->artisan('admin:reset-password')
            ->expectsQuestion('Please enter a username who needs to reset his password', '01')
            ->expectsQuestion('Please enter a password', '')
            ->assertFailed();
        $this->assertSame(2, Administrator::where('password', $original)->count());

        $this->artisan('admin:reset-password')
            ->expectsQuestion('Please enter a username who needs to reset his password', '01')
            ->expectsQuestion('Please enter a password', 'new-fixture')
            ->expectsQuestion('Please confirm the password', 'new-fixture')
            ->assertSuccessful();
        $this->assertSame($original, Administrator::where('username', '1')->firstOrFail()->getAuthPassword());
        $this->assertTrue(Hash::check('new-fixture', Administrator::where('username', '01')->firstOrFail()->getAuthPassword()));
    }

    /**
     * 无可用账号或宿主模型拒绝更新时，不输出重置成功提示。
     *
     * @return void
     */
    public function test_reset_reports_missing_accounts_and_rejected_saves(): void
    {
        $this->artisan('admin:reset-password')->assertFailed();
        $user = Administrator::create(['username' => 'member', 'name' => 'Member', 'password' => bcrypt('original')]);
        Administrator::updating(static fn () => false);

        $this->artisan('admin:reset-password')
            ->expectsQuestion('Please enter a username who needs to reset his password', 'member')
            ->expectsQuestion('Please enter a password', 'not-saved')
            ->expectsQuestion('Please confirm the password', 'not-saved')
            ->doesntExpectOutput('User password reset successfully.')
            ->assertFailed();
        $this->assertTrue(Hash::check('original', $user->fresh()->getAuthPassword()));
    }

    /**
     * 非交互生产迁移被 Laravel 取消时，安装必须停止且不生成脚手架。
     *
     * @return void
     */
    public function test_cancelled_production_migration_prevents_installation(): void
    {
        $this->withoutMockingConsoleOutput();
        $this->app['env'] = 'production';
        config(['admin.auth.initial_password' => 'unused-in-production']);
        $this->assertSame(1, Artisan::call('admin:install', ['--no-interaction' => true]));
        $output = Artisan::output();
        $this->assertStringNotContainsString('unused-in-production', $output);
        $this->assertStringNotContainsString('Done.', $output);
        $this->assertDirectoryDoesNotExist($this->directory.'/Admin');
        $this->assertSame(0, Administrator::count());
    }

    /**
     * 单独禁止播种时，即使迁移正常，安装也必须返回失败。
     *
     * @return void
     */
    public function test_unsuccessful_seeding_stops_before_creating_files(): void
    {
        SeedCommand::prohibit();
        try {
            $this->assertSame(1, Artisan::call('admin:install', ['--no-interaction' => true]));
            $this->assertStringNotContainsString('Done.', Artisan::output());
            $this->assertDirectoryDoesNotExist($this->directory.'/Admin');
            $this->assertSame(0, Administrator::count());
        } finally {
            SeedCommand::prohibit(false);
        }
    }

    /**
     * 即使子命令返回成功，也要核实管理员角色确实已绑定。
     *
     * @return void
     */
    public function test_incomplete_seeding_does_not_report_success(): void
    {
        $this->app->instance(AdminTablesSeeder::class, new class extends AdminTablesSeeder {
            /**
             * 模拟仅创建账号、未分配角色的初始化流程。
             *
             * @return void
             */
            public function run(): void
            {
                Administrator::create(['username' => 'admin', 'name' => 'Member', 'password' => bcrypt('fixture')]);
            }
        });

        $this->assertSame(1, Artisan::call('admin:install', ['--no-interaction' => true]));
        $this->assertStringNotContainsString('Done.', Artisan::output());
        $this->assertDirectoryDoesNotExist($this->directory.'/Admin');
        $this->assertSame(1, Administrator::count());
        $this->assertSame(1, Artisan::call('admin:install', ['--no-interaction' => true]));
        $this->assertDirectoryDoesNotExist($this->directory.'/Admin');
    }

    /**
     * 初始化抛出异常时，保留异常给调用方，不生成文件或显示成功。
     *
     * @return void
     */
    public function test_seeding_exception_stops_installation_without_disclosing_credentials(): void
    {
        config(['admin.auth.initial_password' => 'secret-marker']);
        $this->app->instance(AdminTablesSeeder::class, new class extends AdminTablesSeeder {
            /**
             * 模拟种子写入异常。
             *
             * @return never
             * @throws \RuntimeException 测试预设的写入失败
             */
            public function run(): never
            {
                throw new \RuntimeException('Simulated seed failure');
            }
        });

        try {
            Artisan::call('admin:install', ['--no-interaction' => true]);
            $this->fail('Expected the seeding exception to propagate.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated seed failure', $exception->getMessage());
        }
        $output = Artisan::output();
        $this->assertStringNotContainsString('secret-marker', $output);
        $this->assertStringNotContainsString('Done.', $output);
        $this->assertDirectoryDoesNotExist($this->directory.'/Admin');
    }

    /**
     * 宿主仅有软删除账号或残留权限数据时，安装不得当作空库清表重建。
     *
     * @return void
     */
    public function test_install_never_reseeds_soft_deleted_users_or_existing_role_data(): void
    {
        DB::connection()->getSchemaBuilder()->table('admin_users', static function (Blueprint $table) {
            $table->softDeletes();
        });
        $model = new class extends Administrator {
            use SoftDeletes;
        };
        config(['admin.database.users_model' => $model::class]);
        $user = $model::create(['username' => 'deleted', 'name' => 'Original', 'password' => bcrypt('original')]);
        $user->delete();
        $this->assertSame(1, Artisan::call('admin:install', ['--no-interaction' => true]));
        $this->assertDatabaseCount('admin_users', 1);
        $this->assertDatabaseHas('admin_users', ['username' => 'deleted', 'password' => $user->getAuthPassword()]);
        $this->assertSame(0, $model::count());

        DB::table('admin_users')->delete();
        DB::table('admin_roles')->insert(['name' => 'Existing', 'slug' => 'existing']);
        $this->assertSame(1, Artisan::call('admin:install', ['--no-interaction' => true]));
        $this->assertDatabaseCount('admin_users', 0);
        $this->assertDatabaseHas('admin_roles', ['slug' => 'existing']);
        $this->assertDirectoryDoesNotExist($this->directory.'/Admin');
    }

    /**
     * 管理员转数组、JSON 或作为关联模型输出时隐藏凭据，认证读取保持可用。
     *
     * @return void
     */
    public function test_hidden_credentials_do_not_affect_login_or_user_edits(): void
    {
        config(['admin.auth.initial_password' => 'fixture-pass']);
        $this->seed(AdminTablesSeeder::class);
        $this->postJson('/admin/auth/login', [
            'username' => 'admin', 'password' => 'fixture-pass', 'remember' => true,
        ])->assertOk()->assertJsonPath('status', true);

        $user = Administrator::firstOrFail();
        $this->assertAuthenticatedAs($user, 'admin');
        $hash = $user->getAuthPassword();
        $token = $user->getRememberToken();
        $this->assertNotEmpty($token);
        $this->assertTrue(Hash::check('fixture-pass', $hash));
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
        $this->assertStringNotContainsString($hash, $user->toJson());
        $this->assertStringNotContainsString($token, $user->roles()->first()->load('administrators')->toJson());
        foreach (['auth/users', 'auth/users/'.$user->id, 'auth/users/'.$user->id.'/edit', 'auth/setting'] as $path) {
            $this->get('/admin/'.$path)->assertOk()->assertDontSee($hash, false)->assertDontSee($token, false);
        }

        $this->putJson('/admin/auth/users/'.$user->id, [
            'username' => 'admin', 'name' => 'Edited', 'password' => '', 'password_confirmation' => '',
        ])->assertOk()->assertJsonPath('status', true);
        $user->refresh();
        $this->assertSame('Edited', $user->name);
        $this->assertSame($hash, $user->getAuthPassword());
        $this->assertSame($token, $user->getRememberToken());

        $this->putJson('/admin/auth/users/'.$user->id, [
            'username' => 'admin', 'name' => 'Edited',
            'password' => 'changed-fixture', 'password_confirmation' => 'changed-fixture',
        ])->assertOk()->assertJsonPath('status', true);
        $this->assertTrue(Hash::check('changed-fixture', $user->fresh()->getAuthPassword()));
    }

    /**
     * 宿主可直接复用权限 trait 和自定义认证列，原隐藏字段及普通资料保持不变。
     *
     * @return void
     */
    public function test_independent_admin_model_keeps_custom_hidden_fields(): void
    {
        $user = new class extends Model implements AuthenticatableContract {
            use Authenticatable, HasPermissions;

            protected $hidden = ['private_note'];

            /** @return string 宿主用于密码认证的列名 */
            public function getAuthPasswordName(): string
            {
                return 'credential';
            }

            /** @return string 宿主用于记住登录的列名 */
            public function getRememberTokenName(): string
            {
                return 'session_key';
            }
        };
        $user->forceFill([
            'name' => 'Host', 'credential' => 'hash', 'session_key' => 'token', 'private_note' => 'private',
            'password' => 'previous-hash', 'remember_token' => 'previous-token',
            'google2fa_secret' => 'fixture-secret', 'google2fa_enabled' => true,
        ]);
        $this->assertSame(['name' => 'Host', 'google2fa_enabled' => true], $user->toArray());
        $this->assertSame('hash', $user->getAuthPassword());
        $this->assertSame('token', $user->getRememberToken());
        $this->assertSame('fixture-secret', $user->google2fa_secret);
    }
}
