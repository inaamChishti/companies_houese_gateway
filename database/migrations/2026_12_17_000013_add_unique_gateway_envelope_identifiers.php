<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->unique('gateway_transaction_id');
            $table->unique('gateway_submission_number');
        });
    }

    public function down(): void
    {
        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->dropUnique('filing_drafts_gateway_transaction_id_unique');
            $table->dropUnique('filing_drafts_gateway_submission_number_unique');
        });
    }
};
