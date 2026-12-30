# Dcat Admin

Dcat Admin 是基于 Laravel 的后台系统构建工具，提供用户与角色权限管理、菜单管理、数据表格、表单、详情页和扩展机制，方便快速开发管理后台。

本项目基于 `jqhph/dcat-admin` 维护，适配 Laravel 13。Composer 包名为 `junthink/dcat-admin`，保留 `Dcat\Admin` 命名空间。

## 环境要求

- PHP 8.3 或更高版本，启用 Fileinfo、Zip 扩展。
- Laravel 13。
- Composer。

## 安装

创建 Laravel 项目；已有 Laravel 13 应用可跳过此步：

```bash
composer create-project laravel/laravel my-admin "^13.0"
cd my-admin
```

在 `.env` 中配置已创建的数据库：

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=my_admin
DB_USERNAME=your_username
DB_PASSWORD=your_password
```

通过 Composer 安装：

```bash
composer require junthink/dcat-admin:^3.0 --with-all-dependencies
php artisan admin:publish
php artisan admin:install
php artisan serve
```

首次安装默认创建 `admin` 账号。安装命令不输出初始密码。未预设密码时，在支持隐藏输入的可信交互终端运行 `php artisan admin:reset-password`，输入完整账号并设置新密码，再打开 `http://127.0.0.1:8000/admin` 登录。重置命令不接受非交互模式。

自动化安装可通过部署环境安全注入 `ADMIN_INITIAL_USERNAME` 和 `ADMIN_INITIAL_PASSWORD`。初始化后移除临时配置，使用配置缓存的应用应重新生成缓存。生产环境保留 Laravel 的操作确认。迁移或播种取消、执行失败、管理员初始化不完整时，`admin:install` 返回非零状态，部署流程应停止并检查原因。

部署时，将 Web 服务的根目录指向 Laravel 项目的 `public` 目录。

## 使用

可选的 [CLS 业务日志](docs/cls-logs.md)使用原生 Grid、筛选、行展开与简易分页，支持按日志集自动发现应用主题、单个或全部应用查询、时间、日志级别和关键词筛选，默认关闭，沿用 Dcat 登录和权限。

安装后，主要开发入口如下：

- `config/admin.php`：后台地址、认证、数据库和主题配置。
- `app/Admin/routes.php`：后台路由。
- `app/Admin/Controllers/`：后台控制器，通过 `Dcat\Admin\Grid`、`Dcat\Admin\Form`、`Dcat\Admin\Show` 构建列表、表单和详情页。
- `app/Admin/bootstrap.php`：后台组件和行为的初始化配置。

在 `app/Admin/routes.php` 已有的路由组中注册资源控制器，例如：

```php
$router->resource('posts', 'PostController');
```

后台控制器可参考 `app/Admin/Controllers/HomeController.php`。查看可用管理命令：

```bash
php artisan admin
```

### 升级到 v3.3.4

已有应用无需重装、重置密码或执行新的数据库迁移。版本发布后，在宿主项目内按现有 Composer 约束更新锁文件，并复核包版本和审计结果。本次验证的依赖版本为 `egulias/email-validator 4.0.7`、`league/commonmark 2.13.0`、`nesbot/carbon 3.17.0` 和 `nette/utils 4.1.7`。

```bash
composer update junthink/dcat-admin:3.3.4 egulias/email-validator league/commonmark nesbot/carbon nette/utils --minimal-changes
composer audit --locked --no-dev --abandoned=report
composer audit --locked --abandoned=report
```

- 内置管理员和实现 Laravel 认证接口且使用 `HasPermissions` 的自定义管理员默认隐藏密码、记住登录令牌、`google2fa_secret` 及模型指定的认证列。数组、JSON 和嵌套关联会应用该规则，原有隐藏字段保留。认证代码应直接调用模型的认证方法，额外的敏感列由宿主在模型中声明隐藏。
- 重复安装不会重置已有账号。若只剩软删除账号、没有可用管理员，或用户表为空但已有权限数据，先核对并修复已有数据，避免重新初始化覆盖业务配置。
- 从 v3.3.3 升级时前端文件未变。从更早版本升级时请核对宿主定制的资源，按下文步骤同步静态文件并刷新缓存。

#### 迁移菜单、角色和权限

`php artisan admin:export-seed` 默认生成 `database/seeders/AdminTablesSeeder.php`。也可传入独立类名，例如 `php artisan admin:export-seed AccessSeeder`。同名文件会被替换。仅导出内置菜单、角色、权限及三者关联的标准字段，不导出环境设置、扩展配置或历史、自定义列和账号数据。

恢复前备份并核对目标环境。以 `AccessSeeder` 为例，`php artisan db:seed --class=AccessSeeder` 会在配置的后台连接中**替换权限相关表的数据**。已有账号及其角色绑定保留。若已绑定角色的 ID 与标识不匹配，恢复会中止。设置和扩展应在目标环境单独配置。

显式添加 `--users` 会附带未软删除账号的 ID、用户名、名称、头像、时间戳及对应角色绑定。该文件仅可恢复到账号和账号角色关联表均为空的环境。若源端或目标端将这些资料列用作密码或记住登录令牌，命令会中止。每个账号会获得独立的随机密码，原密码哈希、记住登录令牌和二次验证密钥不迁移。开放访问前逐人重置密码，并按宿主策略重新配置二次验证和其他业务字段。

种子文件仍包含内部路径、权限结构或个人资料，按受限文件保管，避免进入版本库或公共制品。升级不会清理历史导出或流水线日志，需另行核对其可见范围，并处理已暴露的凭据。

### 其他安全更新注意事项

- 内置文件和图片字段只接受原记录已有值，或当前用户在同一存储盘、目录、字段类型和列名下登记的有效上传。自定义直传需接入服务端登记，多实例部署需共享上传登记缓存。升级前尚未保存的上传需要重新上传。
- 创建校验失败时保留待提交文件以便重试。登记过期不会自动删除磁盘文件，清理时应核对实际引用。共享文件字段应使用 `retainable()`。自定义组件表单应返回框架的成功 JSON 响应以完成上传清理。
- 菜单显隐需要菜单更新权限或管理员身份。内置扩展设置默认仅管理员可用，扩展服务提供者应通过 `settingForm()` 返回匹配的设置表单。个人设置不再接受行内编辑，改密需要旧密码和新密码确认。

需要同步前端资源时，重新发布并刷新 CDN 缓存。

```bash
php artisan admin:publish --assets --force
```

修改本仓库的前端源码时，需要 Node.js 22 或更高版本，在仓库根目录执行：

```bash
npm ci
npm run production
```

## 固定顺序与可搜索的 Tab

`Tab` 按添加顺序显示标签，选中项不会自动移到首位。链接式详情页可用 `addLinks()` 一次传入完整顺序，并通过回调只渲染当前内容：

```php
use Dcat\Admin\Widgets\Tab;

$links = [
    'overview' => [
        'title' => '概览',
        'href' => request()->fullUrlWithQuery(['_t' => 'overview', 'page' => 1]),
    ],
    'logs' => [
        'title' => '日志',
        'href' => request()->fullUrlWithQuery(['_t' => 'logs', 'page' => 1]),
    ],
];
$current = request('_t', 'overview');
abort_unless(is_string($current) && isset($links[$current]), 404);

$tab = Tab::make()->withCard()->searchable()->addLinks(
    $links,
    $current,
    fn () => $current === 'overview' ? '概览内容' : '日志内容'
);
```

搜索默认关闭，用 `searchable()` 开启，`searchable(false)` 关闭。开启后仅在标签栏内显示小搜索按钮，点击展开输入框和匹配结果，不增加工具栏行，也不改变标签排列。支持标题与 `addLinks()` 的键名匹配、方向键选择、Enter 跳转、Esc 关闭。

调用方应先按权限过滤链接清单，并校验请求中的当前项；组件不会添加清单之外的搜索入口。原有 `add()`、`addLink()` 用法保持可用，直接按固定顺序调用即可。
