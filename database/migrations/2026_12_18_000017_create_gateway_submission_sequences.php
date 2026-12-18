<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateway_submission_sequences', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedInteger('next_number')->default(1);
            $table->timestamps();
        });

        $max = (int) (DB::table('filing_drafts')
            ->whereNotNull('gateway_submission_number')
            ->max('gateway_submission_number') ?? 0);

        DB::table('gateway_submission_sequences')->insert([
            'id' => 1,
            'next_number' => max(1, $max + 1),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_submission_sequences');
    }
};
