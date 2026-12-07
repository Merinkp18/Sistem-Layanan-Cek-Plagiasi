<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class StaffPasswordResetNotification extends ResetPassword implements ShouldQueue
{
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Tautan Reset Password SILACEK')
            ->greeting('Halo,')
            ->line('Kami menerima permintaan untuk mengatur ulang password akun staf SILACEK Anda.')
            ->action('Atur Ulang Password', $url)
            ->line('Tautan ini hanya dapat digunakan satu kali dan berlaku selama '.config('auth.passwords.staff.expire').' menit.')
            ->line('Jika Anda tidak meminta reset password, abaikan email ini.');
    }
}
