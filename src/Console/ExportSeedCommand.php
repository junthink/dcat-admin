<?php

namespace Dcat\Admin\Console;

use Dcat\Admin\Support\Helper;
use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Facades\DB;

/**
 * 只导出可跨环境迁移的后台资料，不读取设置、扩展配置和认证材料。
 */
class ExportSeedCommand extends GeneratorCommand
{
    /** @var string 命令名称及选项 */
    protected $signature = 'admin:export-seed {classname=AdminTablesSeeder}
                                              {--users : Include user profiles and roles without credentials}';

    /** @var string 命令说明 */
    protected $description = 'Export admin menus, roles and permissions as a database seeder';

    /**
     * 生成仅包含白名单列的种子类。宿主新增列不会随表结构变化自动导出。
     *
     * @return int 写入成功返回零，目标路径或表结构不合法时返回非零
     * @throws \Illuminate\Contracts\Filesystem\FileNotFoundException 种子模板不存在
     */
    public function handle()
    {
        $name = $this->argument('classname');
        if (! Helper::validateClassName($name) || str_contains($name, '\\') || $this->isReservedName($name)) {
            $this->error('Use a single PHP class name for the seeder.');

            return self::FAILURE;
        }

        $seedFile = $this->laravel->databasePath('seeders/'.$name.'.php');
        if (is_link($seedFile)) {
            $this->error('Cannot replace a symbolic link with a seeder.');

            return self::FAILURE;
        }

        $columns = [
            'menu_table'             => ['id', 'parent_id', 'order', 'title', 'icon', 'uri', 'extension', 'show'],
            'permissions_table'      => ['id', 'name', 'slug', 'http_method', 'http_path', 'order', 'parent_id'],
            'roles_table'            => ['id', 'name', 'slug'],
            'permission_menu_table'  => ['permission_id', 'menu_id'],
            'role_menu_table'        => ['role_id', 'menu_id'],
            'role_permissions_table' => ['role_id', 'permission_id'],
        ];
        if ($this->option('users')) {
            $columns['users_table'] = ['id', 'username', 'name', 'avatar'];
            $columns['role_users_table'] = ['role_id', 'user_id'];
        }

        $connection = DB::connection(config('admin.database.connection') ?: null);
        $tables = [];
        foreach ($columns as $key => $fields) {
            $table = config('admin.database.'.$key);
            $available = $connection->getSchemaBuilder()->getColumnListing($table);
            $fields = array_values(array_intersect([...$fields, 'created_at', 'updated_at'], $available));
            if (! $fields) {
                $this->error("No supported columns found for {$key}.");

                return self::FAILURE;
            }
            $query = $connection->table($table)->useWritePdo();

            if ($key === 'users_table') {
                $userModel = config('admin.database.users_model');
                $user = new $userModel();
                // 宿主把认证列映射到标准资料字段时，不能按默认字段含义导出。
                if (array_intersect($fields, [$user->getAuthPasswordName(), $user->getRememberTokenName()])) {
                    $this->error('A user profile field is configured as a credential. User export cancelled.');

                    return self::FAILURE;
                }
                if (in_array('deleted_at', $available, true)) {
                    $query->whereNull('deleted_at');
                }
            }
            if ($key === 'role_users_table') {
                // 软删除账号及其角色关系不能在新库恢复成有效账号。
                $query->whereIn('user_id', array_column($tables['users_table'], 'id'));
            }

            $tables[$key] = $query->get($fields)->map(static fn ($row) => (array) $row)->all();
        }

        $contents = strtr($this->getStub(), [
            'DummyClass'  => $name,
            'DummyTables' => $this->varExport($tables, '        '),
        ]);

        $this->files->ensureDirectoryExists(dirname($seedFile), 0700);
        $this->files->replace($seedFile, $contents, 0600);

        $this->line('<info>Admin tables seed file was created:</info> '.str_replace(base_path(), '', $seedFile));
        $this->line("Use: <info>php artisan db:seed --class={$name}</info>");
        if ($this->option('users')) {
            $this->warn('Import into empty user tables only. Set new passwords with php artisan admin:reset-password.');
        }

        return self::SUCCESS;
    }

    /**
     * 读取内置的后台种子模板。
     *
     * @return string 尚未填充数据的 PHP 源码
     * @throws \Illuminate\Contracts\Filesystem\FileNotFoundException 模板不存在
     */
    protected function getStub()
    {
        return $this->files->get(__DIR__.'/stubs/AdminTablesSeeder.stub');
    }

    /**
     * 将数据库值写成 PHP 字面量，保留换行、引号和美元符号。
     *
     * @param  mixed  $var  数据库字段或表数据
     * @param  string  $indent  当前层级的缩进
     * @return string|int|float 可拼接到模板的字面量
     */
    protected function varExport($var, $indent = '')
    {
        switch (gettype($var)) {

            case 'string':
                return '"'.addcslashes($var, "\\\$\"\r\n\t\v\f").'"';

            case 'array':
                $indexed = array_keys($var) === range(0, count($var) - 1);

                $r = [];

                foreach ($var as $key => $value) {
                    $r[] = "$indent    "
                        .($indexed ? '' : $this->varExport($key).' => ')
                        .$this->varExport($value, "{$indent}    ");
                }

                return "[\n".implode(",\n", $r)."\n".$indent.']';

            case 'boolean':
                return $var ? 'true' : 'false';

            case 'integer':
            case 'double':
                return $var;

            default:
                return var_export($var, true);
        }
    }
}
