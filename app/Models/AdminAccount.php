<?php

namespace App\Models;

use App\Notifications\AdminPasswordResetNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class AdminAccount extends Authenticatable
{
    use Notifiable;

    protected $table = 'admin';

    protected $primaryKey = 'id_admin';

    protected $hidden = ['password'];

    protected $fillable = [
        'nama',
        'username',
        'email',
        'password',
        'role',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('admin_role', function (Builder $query): void {
            $query->where('role', 'admin');
        });
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new AdminPasswordResetNotification($token));
    }

    public function getEmailForPasswordReset(): string
    {
        return (string) $this->email;
    }
}
