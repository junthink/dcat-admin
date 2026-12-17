<?php

namespace Dcat\Admin\Tests;

use Dcat\Admin\Exception\Handler;
use Dcat\Admin\Extend\Setting;
use Dcat\Admin\Form;
use Dcat\Admin\Form\Field\Image;
use Dcat\Admin\Http\Actions\Menu\Show as ToggleMenu;
use Dcat\Admin\Http\JsonResponse;
use Dcat\Admin\Models\Administrator;
use Dcat\Admin\Models\Permission;
use Dcat\Admin\Models\Role;
use Dcat\Admin\Show;
use Dcat\Admin\Support\UploadOwnership;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class SecurityPatchTest extends TestCase
{
    private Administrator $user;

    /** 初始化无角色后台用户及隔离文件盘。 */
    protected function setUp(): void
    {
        parent::setUp();
        $this->user = Administrator::create(['username' => 'member', 'name' => 'Member', 'password' => bcrypt('original')]);
        $this->actingAs($this->user, 'admin');
        Storage::fake('public');
    }

    /** 校验失败时禁止清理请求指定的文件。 */
    public function test_failed_creation_preserves_untrusted_files(): void
    {
        Storage::disk('public')->put('images/other.png', 'original');
        $form = new Form(new Administrator(), function (Form $form) {
            $form->text('name')->required();
            $form->image('avatar');
        });
        $form->store(['name' => '', 'avatar' => 'images/other.png']);
        Storage::disk('public')->assertExists('images/other.png');
        $this->assertSame(1, Administrator::count());
    }

    /** 拒绝未登记文件并保留现有头像。 */
    public function test_foreign_avatar_is_rejected(): void
    {
        Storage::disk('public')->put('images/other.png', 'original');
        $this->putJson('/admin/auth/setting', ['name' => 'Updated', 'avatar' => 'images/other.png'])->assertForbidden();
        $this->assertEmpty($this->user->fresh()->avatar);
        Storage::disk('public')->assertExists('images/other.png');
    }

    /** 上传后允许保存和保留原值，保存后清除临时授权。 */
    public function test_avatar_claim_is_consumed_after_save(): void
    {
        request()->merge(['_id' => 'avatar-test']);
        (new Image('avatar'))->uniqueName()->upload(UploadedFile::fake()->image('photo.png'));
        $path = Storage::disk('public')->allFiles('images')[0];
        $input = ['name' => 'Updated', 'avatar' => $path, 'username' => 'changed'];
        $this->putJson('/admin/auth/setting', $input)->assertOk()->assertJsonPath('status', true);
        $this->assertSame($path, $this->user->fresh()->avatar);
        $this->assertSame('member', $this->user->fresh()->username);
        $this->assertFalse(UploadOwnership::owns('public', $path));
        $this->putJson('/admin/auth/setting', $input)->assertOk()->assertJsonPath('status', true);
        Storage::disk('public')->assertExists($path);
    }

    /** 旧密码错误和行内编辑均不能改变密码，正确旧密码可以改密。 */
    public function test_password_changes_require_current_credentials(): void
    {
        $input = ['name' => 'Updated', 'password' => 'new-password', 'password_confirmation' => 'new-password'];
        $this->putJson('/admin/auth/setting', $input + ['_editable' => 1])->assertStatus(422);
        $this->putJson('/admin/auth/setting', $input)->assertJsonPath('status', false);
        $this->putJson('/admin/auth/setting', ['name' => 'Member', 'old_password' => 'original', 'password' => 'unconfirmed'])
            ->assertJsonPath('status', false);
        $this->putJson('/admin/auth/setting', $input + ['old_password' => 'wrong'])->assertJsonPath('status', false);
        $this->assertTrue(Hash::check('original', $this->user->fresh()->password));
        $this->putJson('/admin/auth/setting', $input + ['old_password' => 'original'])->assertJsonPath('status', true);
        $this->assertTrue(Hash::check('new-password', $this->user->fresh()->password));
    }

    /** 菜单操作需要目标更新权限，扩展设置限管理员。 */
    public function test_builtin_operations_check_permissions(): void
    {
        $setting = new class extends Setting {
            /** 测试用空表单。 */
            public function form() {}
        };
        $action = (new ToggleMenu())->setKey(5);
        $this->assertFalse($setting->passesAuthorization());
        $this->assertFalse($action->passesAuthorization());
        $permission = new Permission();
        $permission->http_path = ['auth/menu/*'];
        $permission->http_method = ['PUT'];
        $role = (new Role())->setRelation('permissions', collect([$permission]));
        $this->actingAs($this->user->fresh()->setRelation('roles', collect([$role])), 'admin');
        $this->assertTrue($action->passesAuthorization());
        $this->assertFalse($setting->passesAuthorization());
    }

    /** 无法解析为注册扩展的标识必须拒绝。 */
    public function test_setting_requires_matching_extension(): void
    {
        $setting = new class extends Setting {
            /** 测试用空表单。 */
            public function form() {}
        };
        $setting->payload(['_extension_' => 'missing.provider']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $setting->extension();
    }

    /** 多文件提交中任一新增值未经登记时保留全部原文件。 */
    public function test_invalid_multiple_upload_cannot_remove_originals(): void
    {
        Storage::disk('public')->put('files/old.txt', 'old');
        $field = new Form\Field\MultipleFile('files');
        $field->setOriginal(['files' => ['files/old.txt']]);
        try {
            $field->prepare(['files/unknown.txt']);
            $this->fail('未登记文件被接受');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        Storage::disk('public')->assertExists('files/old.txt');
    }

    /** 当前用户的其他图片字段也不能直接用作头像。 */
    public function test_upload_is_scoped_to_field(): void
    {
        request()->merge(['_id' => 'other-image']);
        (new Image('cover'))->uniqueName()->upload(UploadedFile::fake()->image('photo.png'));
        $path = Storage::disk('public')->allFiles('images')[0];
        $this->putJson('/admin/auth/setting', ['name' => 'Updated', 'avatar' => $path])->assertForbidden();
        $this->assertTrue(UploadOwnership::owns('public', $path));
    }

    /** 存储失败时保留原文件及待重试的上传登记。 */
    public function test_failed_save_does_not_remove_existing_avatar(): void
    {
        request()->merge(['_id' => 'retry-image']);
        (new Image('avatar'))->uniqueName()->upload(UploadedFile::fake()->image('photo.png'));
        $path = Storage::disk('public')->allFiles('images')[0];
        Storage::disk('public')->put('images/old.png', 'old');
        $this->user->update(['avatar' => 'images/old.png']);
        Administrator::updating(fn () => false);
        $this->putJson('/admin/auth/setting', ['name' => 'Updated', 'avatar' => $path])->assertJsonPath('status', false);
        $this->assertSame('images/old.png', $this->user->fresh()->avatar);
        $this->assertTrue(UploadOwnership::owns('public', $path));
        Storage::disk('public')->assertExists('images/old.png');
    }

    /** 生产页面和 JSON 隐藏底层异常。 */
    public function test_production_errors_are_generic(): void
    {
        config(['app.debug' => false]);
        $error = new \RuntimeException('private detail');
        $this->assertStringNotContainsString('private detail', (string) (new Handler())->render($error));
        $this->assertStringNotContainsString('private detail', json_encode((new JsonResponse())->withException($error)->toArray()));
    }

    /** 未强制协议时沿用 HTTPS。 */
    public function test_secure_request_keeps_https(): void
    {
        config(['admin.https' => false, 'admin.secure' => false]);
        url()->setRequest(Request::create('https://example.test/admin'));
        $this->assertSame('https://example.test/admin/auth/setting', admin_url('auth/setting'));
    }

    /** 文件名和头像地址的引号不能打断 HTML 属性。 */
    public function test_preview_attributes_are_escaped(): void
    {
        foreach (['image', 'file'] as $type) {
            $field = (new Show\Field('avatar'))->setParent((new Show())->model($this->user));
            $field->value("https://example.test/a'b.png");
            $field->$type()->render();
            $this->assertStringContainsString('a&#039;b.png', $field->value());
        }
    }
}
