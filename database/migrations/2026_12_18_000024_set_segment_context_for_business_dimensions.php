<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('taxonomy_mappings')->where('field_code', 'metadata_accounts_type')->update([
            'dimensions' => json_encode([[
                'dimension' => 'bus:AccountsTypeDimension',
                'member' => 'bus:FullAccounts',
                'context_element' => 'segment',
            ]]),
            'updated_at' => now(),
        ]);

        DB::table('taxonomy_mappings')->where('field_code', 'metadata_accounting_standards')->update([
            'dimensions' => json_encode([[
                'dimension' => 'bus:AccountingStandardsDimension',
                'member' => 'bus:Micro-entities',
                'context_element' => 'segment',
            ]]),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('taxonomy_mappings')->whereIn('field_code', [
            'metadata_accounts_type',
            'metadata_accounting_standards',
        ])->update(['updated_at' => now()]);
    }
};
