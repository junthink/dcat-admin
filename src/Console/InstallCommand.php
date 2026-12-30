<?php

namespace Dcat\Admin\Console;

use Dcat\Admin\Models\AdminTablesSeeder;
use Illuminate\Console\Command;

/**
 * 迁移并初始化后台，只有数据库准备完成后才生成应用文件。
 */
class InstallCommand extends Command
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $signature = 'admin:install';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Install the admin package';

    /**
     * Install directory.
     *
     * @var string
     */
    protected $directory = '';

    /**
     * 数据库初始化成功后才创建后台目录，保留子命令的失败状态。
     *
     * @return int 安装退出码
     */
    public function handle()
    {
        if ($status = $this->initDatabase()) {
            return $status;
        }

        $this->initAdminDirectory();

        $this->info('Done.');

        return self::SUCCESS;
    }

    /**
     * 迁移数据表并核实首次创建的管理员，避免将初始密码写入命令输出。
     *
     * @return int 迁移、初始化或账号核验失败时返回非零退出码
     */
    public function initDatabase()
    {
        if ($status = $this->call('migrate')) {
            return $status;
        }

        $userModel = config('admin.database.users_model');

        // 初始化会清表，不能将软删除或被宿主全局作用域隐藏的账号当成空库。
        $installed = $userModel::withoutGlobalScopes()->useWritePdo()->exists();
        $users = $userModel::query()->useWritePdo();

        if (! $installed) {
            // 账号表为空也可能是部分迁移的旧库，拒绝覆盖已有权限或复用孤立的角色关联。
            $connection = (new $userModel())->getConnection();
            foreach (['roles', 'permissions', 'menu', 'role_users', 'role_permissions', 'role_menu', 'permission_menu'] as $key) {
                if ($connection->table(config("admin.database.{$key}_table"))->useWritePdo()->exists()) {
                    $this->error('Existing admin data found without users. Check the database before installing.');

                    return self::FAILURE;
                }
            }

            if ($status = $this->call('db:seed', ['--class' => AdminTablesSeeder::class])) {
                return $status;
            }

            $users->where('username', config('admin.auth.initial_username', 'admin'));
        }

        // 复装允许管理员改名，但不能把上次只写入账号、尚未绑定角色的残缺状态当成成功。
        if (! $installed || config('admin.permission.enable')) {
            $roleModel = config('admin.database.roles_model');
            $users->whereHas('roles', static fn ($roles) => $roles->where('slug', $roleModel::ADMINISTRATOR));
        }
        if (! $users->exists()) {
            $this->error('Administrator account or role was not initialized.');

            return self::FAILURE;
        }

        if ($installed) {
            return self::SUCCESS;
        }

        $this->info('Administrator account created.');
        if (! config('admin.auth.initial_password')) {
            $this->line('Run php artisan admin:reset-password to set a password before signing in.');
        }

        return self::SUCCESS;
    }

    /**
     * Set admin directory.
     *
     * @return void
     */
    protected function setDirectory()
    {
        $this->directory = config('admin.directory');
    }

    /**
     * Initialize the admin directory.
     *
     * @return void
     */
    protected function initAdminDirectory()
    {
        $this->setDirectory();

        if (is_dir($this->directory)) {
            $this->warn("{$this->directory} directory already exists !");

            return;
        }

        $this->makeDir('/');
        $this->line('<info>Admin directory was created:</info> '.str_replace(base_path(), '', $this->directory));

        $this->makeDir('Controllers');
        $this->makeDir('Metrics/Examples');

        $this->createHomeController();
        $this->createAuthController();
        $this->createMetricCards();

        $this->createBootstrapFile();
        $this->createRoutesFile();
    }

    /**
     * Create HomeController.
     *
     * @return void
     */
    public function createHomeController()
    {
        $homeController = $this->directory.'/Controllers/HomeController.php';
        $contents = $this->getStub('HomeController');

        $this->laravel['files']->put(
            $homeController,
            str_replace(
                ['DummyNamespace', 'MetricsNamespace'],
                [$this->namespace('Controllers'), $this->namespace('Metrics\\Examples')],
                $contents
            )
        );
        $this->line('<info>HomeController file was created:</info> '.str_replace(base_path(), '', $homeController));
    }

    /**
     * Create AuthController.
     *
     * @return void
     */
    public function createAuthController()
    {
        $authController = $this->directory.'/Controllers/AuthController.php';
        $contents = $this->getStub('AuthController');

        $this->laravel['files']->put(
            $authController,
            str_replace(
                ['DummyNamespace'],
                [$this->namespace('Controllers')],
                $contents
            )
        );
        $this->line('<info>AuthController file was created:</info> '.str_replace(base_path(), '', $authController));
    }

    /**
     * @return void
     */
    public function createMetricCards()
    {
        $map = [
            '/Metrics/Examples/NewUsers.php'      => 'metrics/NewUsers',
            '/Metrics/Examples/NewDevices.php'    => 'metrics/NewDevices',
            '/Metrics/Examples/ProductOrders.php' => 'metrics/ProductOrders',
            '/Metrics/Examples/Sessions.php'      => 'metrics/Sessions',
            '/Metrics/Examples/Tickets.php'       => 'metrics/Tickets',
            '/Metrics/Examples/TotalUsers.php'    => 'metrics/TotalUsers',
        ];

        $namespace = $this->namespace('Metrics\\Examples');

        foreach ($map as $path => $stub) {
            $this->laravel['files']->put(
                $this->directory.$path,
                str_replace(
                    'DummyNamespace',
                    $namespace,
                    $this->getStub($stub)
                )
            );
        }
    }

    /**
     * @param  string  $name
     * @return string
     */
    protected function namespace($name = null)
    {
        $base = str_replace('\\Controllers', '\\', config('admin.route.namespace'));

        return trim($base, '\\').($name ? "\\{$name}" : '');
    }

    /**
     * Create routes file.
     *
     * @return void
     */
    protected function createBootstrapFile()
    {
        $file = $this->directory.'/bootstrap.php';

        $contents = $this->getStub('bootstrap');
        $this->laravel['files']->put($file, $contents);
        $this->line('<info>Bootstrap file was created:</info> '.str_replace(base_path(), '', $file));
    }

    /**
     * Create routes file.
     *
     * @return void
     */
    protected function createRoutesFile()
    {
        $file = $this->directory.'/routes.php';

        $contents = $this->getStub('routes');
        $this->laravel['files']->put($file, str_replace('DummyNamespace', $this->namespace('Controllers'), $contents));
        $this->line('<info>Routes file was created:</info> '.str_replace(base_path(), '', $file));
    }

    /**
     * Get stub contents.
     *
     * @param $name
     * @return string
     */
    protected function getStub($name)
    {
        return $this->laravel['files']->get(__DIR__."/stubs/$name.stub");
    }

    /**
     * Make new directory.
     *
     * @param  string  $path
     */
    protected function makeDir($path = '')
    {
        $this->laravel['files']->makeDirectory("{$this->directory}/$path", 0755, true, true);
    }
}
