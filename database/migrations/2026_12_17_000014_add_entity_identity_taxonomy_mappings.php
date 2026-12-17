<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            ['company_name', 'Entity legal or registered name', 'Entity information'],
            ['company_number', 'Companies House registered number', 'Entity information'],
        ] as [$field, $label, $statement]) {
            DB::table('taxonomy_mappings')->insertOrIgnore([
                'field_code' => $field,
                'label' => $label,
                'statement' => $statement,
                'context_type' => 'instant',
                'unit' => 'pure',
                'qname' => null,
                'namespace' => null,
                'dimensions' => null,
                'sign_rule' => 'as_reported',
                'status' => 'PENDING',
                'taxonomy_version' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('taxonomy_mappings')->whereIn('field_code', ['company_name', 'company_number'])->delete();
    }
};
