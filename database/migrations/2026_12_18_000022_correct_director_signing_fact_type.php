<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('taxonomy_mappings')
            ->where('field_code', 'metadata_director_signing')
            ->update(['fact_type' => 'empty', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('taxonomy_mappings')
            ->where('field_code', 'metadata_director_signing')
            ->update(['fact_type' => 'text', 'updated_at' => now()]);
    }
};
