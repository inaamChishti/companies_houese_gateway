<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->index(['organization_id', 'created_at']);
        });

        $organizationId = DB::table('organizations')->insertGetId([
            'name' => 'Default Organisation',
            'slug' => 'default',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('users')->whereNull('organization_id')->update(['organization_id' => $organizationId]);

        foreach (DB::table('filing_drafts')->whereNull('organization_id')->get(['id', 'user_id']) as $draft) {
            $userOrganizationId = DB::table('users')->where('id', $draft->user_id)->value('organization_id');
            DB::table('filing_drafts')->where('id', $draft->id)->update(['organization_id' => $userOrganizationId ?: $organizationId]);
        }
    }

    public function down(): void
    {
        Schema::table('filing_drafts', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'created_at']);
            $table->dropConstrainedForeignId('organization_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
        });
        Schema::dropIfExists('organizations');
    }
};
