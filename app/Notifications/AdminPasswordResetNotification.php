<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class AdminPasswordResetNotification extends ResetPassword implements ShouldQueue
{
    protected function resetUrl($notifiable): string
    {
        return url(route('admin.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));
    }

    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Tautan Reset Password Admin SILACEK')
            ->greeting('Halo,')
            ->line('Kami menerima permintaan untuk mengatur ulang password akun Admin SILACEK Anda.')
            ->action('Atur Ulang Password', $url)
            ->line('Tautan ini hanya dapat digunakan satu kali dan berlaku selama '.config('auth.passwords.admin_accounts.expire').' menit.')
            ->line('Jika Anda tidak meminta reset password, abaikan email ini.');
    }
}
