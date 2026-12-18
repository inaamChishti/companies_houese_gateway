<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class FilingDraft extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'imported_figures' => 'array',
        'calculated_figures' => 'array',
        'validation_errors' => 'array',
        'disclosures' => 'array',
        'company_auth_code' => 'encrypted',
        'accountant_reviewed_at' => 'datetime',
        'director_approval_date' => 'date',
        'director_approved_at' => 'datetime',
        'approved_snapshot' => 'array',
        'ixbrl_validation' => 'array',
        'prepared_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (FilingDraft $draft) {
            if (! $draft->organization_id && $draft->user_id) {
                $draft->organization_id = User::whereKey($draft->user_id)->value('organization_id');
            }
        });

        static::updating(function (FilingDraft $draft) {
            if ($draft->getOriginal('approved_snapshot')) {
                $protected = [
                    'company_number', 'company_name', 'company_status', 'period_start', 'period_end',
                    'imported_figures', 'calculated_figures', 'validation_errors', 'disclosures',
                    'accountant_review_status', 'accountant_review_notes', 'accountant_reviewed_by',
                    'accountant_reviewed_at', 'director_name', 'director_approval_date',
                    'director_approved_at', 'director_approved_by', 'approved_snapshot',
                    'snapshot_hash', 'snapshot_version', 'company_auth_code',
                ];
                foreach ($protected as $attribute) {
                    if ($draft->isDirty($attribute)) {
                        throw new LogicException('Approved filing snapshot is immutable. Create a new draft to change filing data.');
                    }
                }
            }
        });

        static::deleting(function (FilingDraft $draft) {
            if ($draft->approved_snapshot) {
                throw new LogicException('Approved filing drafts cannot be deleted.');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(FilingDraftChange::class)->orderBy('id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FilingSubmission::class)->latest();
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(FilingSnapshot::class)->orderBy('version');
    }
}
