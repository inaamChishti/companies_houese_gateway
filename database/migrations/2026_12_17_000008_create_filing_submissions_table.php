<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('filing_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filing_draft_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('mode')->default('simulated');
            $table->string('status')->default('queued');
            $table->string('idempotency_key', 64)->unique();
            $table->string('submission_reference')->unique();
            $table->string('gateway_transaction_id')->nullable();
            $table->unsignedInteger('poll_count')->default(0);
            $table->json('request_metadata')->nullable();
            $table->json('response_metadata')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('last_polled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('filing_submissions');
    }
};
