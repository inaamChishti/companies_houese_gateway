<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FilingSnapshot extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'payload' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Filing snapshots are immutable.'));
        static::deleting(fn () => throw new LogicException('Filing snapshots are immutable.'));
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(FilingDraft::class, 'filing_draft_id');
    }
}
