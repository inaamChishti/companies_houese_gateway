<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->json('calculated_figures')->nullable()->after('imported_figures');
        });
    }

    public function down(): void
    {
        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->dropColumn('calculated_figures');
        });
    }
};
