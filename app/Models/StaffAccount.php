<?php

namespace App\Models;

use App\Notifications\StaffPasswordResetNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class StaffAccount extends Authenticatable
{
    use Notifiable;

    protected $table = 'registrasi';

    protected $primaryKey = 'id_registrasi';

    public $timestamps = false;

    protected $hidden = ['password'];

    protected $fillable = [
        'nama_lengkap',
        'nip',
        'email',
        'no_hp',
        'password',
        'status',
    ];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('approved_staff', function (Builder $query): void {
            $query->where('status', 'disetujui');
        });
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new StaffPasswordResetNotification($token));
    }

    public function getEmailForPasswordReset(): string
    {
        return $this->email;
    }
}
