<?php

namespace Dcat\Admin\Http\Controllers;

use Dcat\Admin\Admin;
use Dcat\Admin\Form;
use Dcat\Admin\Http\Repositories\Administrator;
use Dcat\Admin\Layout\Content;
use Dcat\Admin\Traits\HasFormResponse;
use Illuminate\Auth\GuardHelpers;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    use HasFormResponse;

    /**
     * @var string
     */
    protected $view = 'admin::pages.login';

    /**
     * @var string
     */
    protected $redirectTo;

    /**
     * Show the login page.
     *
     * @return Content|\Illuminate\Http\RedirectResponse
     */
    public function getLogin(Content $content)
    {
        if ($this->guard()->check()) {
            return redirect($this->getRedirectPath());
        }

        return $content->full()->body(view($this->view));
    }

    /**
     * Handle a login request.
     *
     * @param  Request  $request
     * @return mixed
     */
    public function postLogin(Request $request)
    {
        $credentials = $request->only([$this->username(), 'password']);
        $remember = config('admin.auth.remember') && $request->boolean('remember');

        /** @var \Illuminate\Validation\Validator $validator */
        $validator = Validator::make($credentials, [
            $this->username()   => 'required|string|max:120',
            'password'          => 'required|string|max:4096',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorsResponse($validator);
        }

        $key = 'dcat-login:'.hash('sha256', Admin::app()->getName().'|'.Str::lower($credentials[$this->username()]).'|'.$request->ip());
        $attempts = max(1, (int) config('admin.auth.throttle.max_attempts', 5));
        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            $seconds = RateLimiter::availableIn($key);

            return response()->json([
                'status' => false,
                'message' => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]),
            ], 429, ['Retry-After' => $seconds]);
        }

        if ($this->guard()->attempt($credentials, $remember)) {
            RateLimiter::clear($key);

            return $this->sendLoginResponse($request);
        }

        RateLimiter::hit($key, max(1, (int) config('admin.auth.throttle.decay_seconds', 60)));

        return $this->validationErrorsResponse([
            $this->username() => $this->getFailedLoginMessage(),
        ]);
    }

    /**
     * User logout.
     *
     * @return Redirect|string
     */
    public function getLogout(Request $request)
    {
        $this->guard()->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $path = admin_url('auth/login');
        if ($request->pjax()) {
            return "<script>location.href = '$path';</script>";
        }

        return redirect($path);
    }

    /**
     * User setting page.
     *
     * @param  Content  $content
     * @return Content
     */
    public function getSetting(Content $content)
    {
        $form = $this->settingForm();
        $form->tools(
            function (Form\Tools $tools) {
                $tools->disableList();
            }
        );

        return $content
            ->title(trans('admin.user_setting'))
            ->body($form->edit(Admin::user()->getKey()));
    }

    /**
     * 更新当前账号资料，拒绝通用行内编辑请求。
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function putSetting()
    {
        // 个人资料不支持通用行内编辑，防止校验后重新映射敏感字段。
        abort_if(request()->hasAny(['_editable', '_orderable']), 422);

        return $this->settingForm()->update(Admin::user()->getKey());
    }

    /**
     * 在实际改密时验证当前用户的旧密码。
     *
     * @return bool 旧密码是否有效
     */
    protected function validateCredentialsWhenUpdatingPassword()
    {
        $old = request('old_password');

        return is_string($old) && $old !== ''
            && $this->guard()->getProvider()->validateCredentials(Admin::user(), ['password' => $old]);
    }

    /**
     * 创建个人设置表单，保存前校验旧密码与新密码确认值。
     *
     * @return Form
     */
    protected function settingForm()
    {
        $validatePassword = fn () => $this->validateCredentialsWhenUpdatingPassword();

        return new Form(new Administrator(), function (Form $form) use ($validatePassword) {
            $form->action(admin_url('auth/setting'));

            $form->disableCreatingCheck();
            $form->disableEditingCheck();
            $form->disableViewCheck();

            $form->tools(function (Form\Tools $tools) {
                $tools->disableView();
                $tools->disableDelete();
            });

            $form->display('username', trans('admin.username'));
            $form->text('name', trans('admin.name'))->required();
            $form->image('avatar', trans('admin.avatar'))->autoUpload();

            $form->password('old_password', trans('admin.old_password'));

            $form->password('password', trans('admin.password'))
                ->minLength(5)
                ->maxLength(20)
                ->customFormat(function ($v) {
                    /** @var \Illuminate\Support\Fluent $this */
                    if ($v == $this->password) {
                        return;
                    }

                    return $v;
                });
            $form->password('password_confirmation', trans('admin.password_confirmation'))->same('password');

            $form->ignore(['username', 'password_confirmation', 'old_password']);

            $form->saving(function (Form $form) use ($validatePassword) {
                if ($form->password) {
                    if (! is_string($form->password) || ! $validatePassword()) {
                        return $form->validationErrorsResponse(['old_password' => [trans('admin.old_password_error')]]);
                    }
                    if ($form->password !== request('password_confirmation')) {
                        return $form->validationErrorsResponse(['password_confirmation' => [trans('validation.same', [
                            'attribute' => trans('admin.password_confirmation'), 'other' => trans('admin.password'),
                        ])]]);
                    }

                    $form->password = bcrypt($form->password);
                }

                if (! $form->password) {
                    $form->deleteInput('password');
                }
            });

            $form->saved(function (Form $form, $updated) {
                if (! $updated) {
                    return $form->response()->error(trans('admin.update_failed'));
                }

                return $form
                    ->response()
                    ->success(trans('admin.update_succeeded'))
                    ->redirect('auth/setting');
            });
        });
    }

    /**
     * @return string|\Symfony\Component\Translation\TranslatorInterface
     */
    protected function getFailedLoginMessage()
    {
        return Lang::has('admin.auth_failed')
            ? trans('admin.auth_failed')
            : 'These credentials do not match our records.';
    }

    /**
     * Get the post login redirect path.
     *
     * @return string
     */
    protected function getRedirectPath()
    {
        return $this->redirectTo ?: admin_url('/');
    }

    /**
     * Send the response after the user was authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Symfony\Component\HttpFoundation\Response
     */
    protected function sendLoginResponse(Request $request)
    {
        $request->session()->regenerate();

        $path = $this->getRedirectPath();

        return $this->response()
            ->success(trans('admin.login_successful'))
            ->locationToIntended($path)
            ->locationIf(Admin::app()->getEnabledApps(), $path)
            ->send();
    }

    /**
     * Get the login username to be used by the controller.
     *
     * @return string
     */
    protected function username()
    {
        return 'username';
    }

    /**
     * Get the guard to be used during authentication.
     *
     * @return \Illuminate\Contracts\Auth\StatefulGuard|GuardHelpers
     */
    protected function guard()
    {
        return Admin::guard();
    }
}
