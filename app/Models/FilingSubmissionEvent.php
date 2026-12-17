<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FilingSubmissionEvent extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['metadata' => 'array', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Submission events are append-only.'));
        static::deleting(fn () => throw new LogicException('Submission events are append-only.'));
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(FilingSubmission::class, 'filing_submission_id');
    }
}
