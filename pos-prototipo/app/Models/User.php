<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['tenant_id', 'name', 'email', 'rol', 'password', 'activo', 'mfa_secreto', 'mfa_activo'];

    protected $hidden = ['password', 'remember_token', 'mfa_secreto'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
            'mfa_activo' => 'boolean',
            'mfa_secreto' => 'encrypted', // el secreto TOTP no queda en texto plano en la base
        ];
    }
}
