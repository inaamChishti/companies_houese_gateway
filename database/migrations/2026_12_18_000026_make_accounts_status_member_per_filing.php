<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('taxonomy_mappings')->where('field_code', 'metadata_accounts_status')->update([
            'dimensions' => json_encode([[
                'dimension' => 'bus:AccountsStatusDimension',
                'context_element' => 'segment',
            ]]),
            'requires_dimension' => true,
            'status' => 'PENDING',
            'verified_by' => null,
            'verified_at' => null,
            'verification_notes' => null,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('taxonomy_mappings')->where('field_code', 'metadata_accounts_status')->update([
            'dimensions' => null,
            'status' => 'PENDING',
            'verified_by' => null,
            'verified_at' => null,
            'verification_notes' => null,
            'updated_at' => now(),
        ]);
    }
};
