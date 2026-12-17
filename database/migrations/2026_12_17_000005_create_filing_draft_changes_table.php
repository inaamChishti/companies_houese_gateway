<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('filing_draft_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filing_draft_id')->constrained('filing_drafts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('action', 40);
            $table->json('before_data');
            $table->json('after_data');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['filing_draft_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('filing_draft_changes');
    }
};
