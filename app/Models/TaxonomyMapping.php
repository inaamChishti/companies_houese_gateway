<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxonomyMapping extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'dimensions' => 'array',
        'verified_at' => 'datetime',
    ];

    public function isUsable(): bool
    {
        return $this->status === 'APPROVED'
            && filled($this->qname)
            && filled($this->namespace)
            && filled($this->taxonomy_version)
            && in_array($this->sign_rule, ['positive', 'negative', 'as_reported'], true)
            && in_array($this->context_type, ['instant', 'duration'], true)
            && in_array($this->unit, ['GBP', 'pure'], true)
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
                || ! preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*:[A-Za-z_][A-Za-z0-9_.-]*$/', (string) ($dimension['member'] ?? ''))) {
                return false;
            }
        }

        return true;
    }
}
