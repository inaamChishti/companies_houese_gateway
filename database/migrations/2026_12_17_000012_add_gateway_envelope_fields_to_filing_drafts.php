<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->text('company_auth_code')->nullable();
            $table->string('gateway_transaction_id', 32)->nullable();
            $table->string('gateway_submission_number', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->dropColumn(['company_auth_code', 'gateway_transaction_id', 'gateway_submission_number']);
        });
    }
};
