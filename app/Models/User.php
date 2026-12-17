<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected static function booted(): void
    {
        static::deleting(function (User $user) {
            if (FilingSnapshot::where('created_by', $user->id)->exists() || FilingDraft::where('user_id', $user->id)->whereNotNull('approved_snapshot')->exists()) {
                throw new \LogicException('Users linked to approved filing snapshots cannot be deleted.');
            }
        });
    }

    protected $fillable = ['name', 'email', 'password', 'is_admin', 'is_accountant'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_admin' => 'boolean',
        'is_accountant' => 'boolean',
    ];
}
