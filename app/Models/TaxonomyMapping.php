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
            && in_array($this->unit, ['GBP', 'pure'], true);
    }
}
