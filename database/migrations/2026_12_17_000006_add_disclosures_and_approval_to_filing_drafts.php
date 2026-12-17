<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->json('disclosures')->nullable();
            $table->string('accountant_review_status')->default('pending');
            $table->text('accountant_review_notes')->nullable();
            $table->foreignId('accountant_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accountant_reviewed_at')->nullable();
            $table->string('director_name')->nullable();
            $table->date('director_approval_date')->nullable();
            $table->timestamp('director_approved_at')->nullable();
            $table->foreignId('director_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('approved_snapshot')->nullable();
            $table->string('snapshot_hash', 64)->nullable()->index();
            $table->unsignedInteger('snapshot_version')->default(0);
            $table->string('ixbrl_path')->nullable();
            $table->json('ixbrl_validation')->nullable();
            $table->string('package_path')->nullable();
            $table->string('package_hash', 64)->nullable();
            $table->timestamp('prepared_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('accountant_reviewed_by');
            $table->dropConstrainedForeignId('director_approved_by');
            $table->dropColumn([
                'disclosures', 'accountant_review_status', 'accountant_review_notes',
                'accountant_reviewed_at', 'director_name', 'director_approval_date',
                'director_approved_at', 'approved_snapshot', 'snapshot_hash',
                'snapshot_version', 'ixbrl_path', 'ixbrl_validation', 'package_path',
                'package_hash', 'prepared_at',
            ]);
        });
    }
};
