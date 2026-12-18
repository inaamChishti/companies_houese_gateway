<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxonomyMapping extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'dimensions' => 'array',
        'requires_dimension' => 'boolean',
        'verified_at' => 'datetime',
    ];

    public function isUsable(): bool
    {
        return $this->status === 'APPROVED'
            && filled($this->qname)
            && filled($this->namespace)
            && filled($this->taxonomy_version)
            && filled($this->verified_by)
            && filled($this->verified_at)
            && filled($this->verification_notes)
            && in_array($this->sign_rule, ['positive', 'negative', 'as_reported'], true)
            && in_array($this->context_type, ['instant', 'duration'], true)
            && in_array($this->unit, ['GBP', 'pure'], true)
            && in_array($this->fact_type, ['numeric', 'text', 'date', 'boolean', 'empty'], true)
            && (! $this->requires_dimension || ! empty($this->dimensions))
            && $this->dimensionsAreValid();
    }

    private function dimensionsAreValid(): bool
    {
        $dimensions = $this->dimensions ?? [];
        if ($dimensions === []) {
            return true;
        }
        if (isset($dimensions['dimension'], $dimensions['member'])) {
            $dimensions = [$dimensions];
        }
        if (! is_array($dimensions)) {
            return false;
        }

        foreach ($dimensions as $dimension) {
            if (! is_array($dimension)
                || ! preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*:[A-Za-z_][A-Za-z0-9_.-]*$/', (string) ($dimension['dimension'] ?? ''))
                || ($this->field_code !== 'metadata_accounts_status' && ! preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*:[A-Za-z_][A-Za-z0-9_.-]*$/', (string) ($dimension['member'] ?? '')))
                || ($this->field_code === 'metadata_accounts_status' && isset($dimension['member']) && ! in_array($dimension['member'], ['bus:AuditExempt-NoAccountantsReport', 'bus:AuditExemptWithAccountantsReport'], true))
                || ($this->requires_dimension && ! in_array($dimension['context_element'] ?? null, ['segment', 'scenario'], true))) {
                return false;
            }
        }

        return true;
    }
}
