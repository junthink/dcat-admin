<?php

namespace Dcat\Admin\Console;

use Illuminate\Console\Command;

/**
 * 在可信终端为指定后台账号设置新密码。
 */
class ResetPasswordCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:reset-password';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reset password for a specific admin user';

    /**
     * 交互选择账号并确认新密码，按管理员模型声明的认证列保存哈希。
     *
     * @return int 重置成功返回零，无交互输入或保存失败时返回非零
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException 输入期间账号被移除或改名
     * @throws \Symfony\Component\Console\Exception\RuntimeException 终端无法隐藏密码输入
     */
    public function handle()
    {
        if (! $this->input->isInteractive()) {
            $this->error('Password reset requires an interactive terminal.');

            return self::FAILURE;
        }

        $userModel = config('admin.database.users_model');
        $model = new $userModel();
        $usernames = $model->newQuery()->useWritePdo()->pluck('username', $model->getKeyName());
        if ($usernames->isEmpty()) {
            $this->error('No administrator accounts found.');

            return self::FAILURE;
        }

        do {
            $username = $this->askWithCompletion('Please enter a username who needs to reset his password', $usernames->values()->all());
            if ($username === null || $username === '') {
                return self::FAILURE;
            }
            // 数字形式的用户名也须按字符串匹配，例如 01 和 1 可能是两个账号。
            $id = $usernames->search($username, true);
            if ($id === false) {
                $this->error('The specified user does not exist.');
            }
        } while ($id === false);

        do {
            // 终端不支持隐藏输入时禁止回退到明文显示。
            $password = $this->secret('Please enter a password', false);
            if ($password === null || $password === '') {
                return self::FAILURE;
            }
            $confirmed = $password === $this->secret('Please confirm the password', false);
            if (! $confirmed) {
                $this->error('The passwords entered twice do not match, please re-enter');
            }
        } while (! $confirmed);

        $user = $model->newQuery()->useWritePdo()->where('username', $username)->findOrFail($id);
        $user->setAttribute($user->getAuthPasswordName(), bcrypt($password));
        if (! $user->save()) {
            $this->error('Unable to save the new password.');

            return self::FAILURE;
        }

        $this->info('User password reset successfully.');

        return self::SUCCESS;
    }
}
