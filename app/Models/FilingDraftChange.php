<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FilingDraftChange extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Filing draft change records are append-only.'));
        static::deleting(fn () => throw new \LogicException('Filing draft change records are append-only.'));
    }

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'before_data' => 'array',
        'after_data' => 'array',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
