<?php

namespace App\Services;

use App\Models\TaxonomyMapping;

class TaxonomyMappingService
{
    public function readiness(): array
    {
        $mappings = TaxonomyMapping::orderBy('field_code')->get();
        $missing = $mappings->filter(function ($mapping) {
            return ! $mapping->isUsable()
                || ! in_array($mapping->context_type, ['instant', 'duration'], true)
                || ! in_array($mapping->unit, ['GBP', 'pure'], true);
        })->pluck('field_code')->values()->all();

        return [
            'total' => $mappings->count(),
            'approved' => $mappings->count() - count($missing),
            'missing' => $missing,
            'ready' => $mappings->isNotEmpty() && $missing === [],
        ];
    }
}
