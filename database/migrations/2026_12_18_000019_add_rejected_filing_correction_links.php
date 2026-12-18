<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->foreignId('correction_of_draft_id')->nullable()->after('user_id')->constrained('filing_drafts')->nullOnDelete();
            $table->foreignId('correction_of_submission_id')->nullable()->after('correction_of_draft_id')->constrained('filing_submissions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('correction_of_submission_id');
            $table->dropConstrainedForeignId('correction_of_draft_id');
        });
    }
};
