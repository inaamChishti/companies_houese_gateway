<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (! $user->organization_id && Schema::hasTable('organizations')) {
                $organization = Organization::firstOrCreate(
                    ['slug' => 'default'],
                    ['name' => 'Default Organisation']
                );
                $user->organization_id = $organization->id;
            }
        });

        static::deleting(function (User $user) {
            if (FilingSnapshot::where('created_by', $user->id)->exists() || FilingDraft::where('user_id', $user->id)->whereNotNull('approved_snapshot')->exists()) {
                throw new \LogicException('Users linked to approved filing snapshots cannot be deleted.');
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_admin' => 'boolean',
        'is_accountant' => 'boolean',
    ];
}
