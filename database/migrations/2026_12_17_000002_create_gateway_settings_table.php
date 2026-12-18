<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateway_settings', function (Blueprint $table) {
            $table->id();
            $table->text('companies_house_api_key')->nullable();
            $table->string('gateway_mode')->default('test');
            $table->string('sender_id')->nullable();
            $table->string('presenter_id')->nullable();
            $table->text('presenter_authentication_code')->nullable();
            $table->string('accounts_taxonomy_version')->nullable();
            $table->string('supported_filing_variant')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_settings');
    }
};
