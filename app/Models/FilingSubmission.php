<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FilingSubmission extends Model
{
    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('Submission records and their status history cannot be deleted.'));
    }

    protected $guarded = ['id'];

    protected $casts = [
        'request_metadata' => 'array',
        'response_metadata' => 'array',
        'submitted_at' => 'datetime',
        'last_polled_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function draft(): BelongsTo
    {
        return $this->belongsTo(FilingDraft::class, 'filing_draft_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function events()
    {
        return $this->hasMany(FilingSubmissionEvent::class)->orderBy('id');
    }
}
