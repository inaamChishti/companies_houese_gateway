<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FilingDraft extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'imported_figures' => 'array',
        'calculated_figures' => 'array',
        'validation_errors' => 'array',
    ];
}
