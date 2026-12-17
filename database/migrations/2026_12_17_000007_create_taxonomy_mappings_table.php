<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxonomy_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('field_code')->unique();
            $table->string('label');
            $table->string('statement');
            $table->string('context_type');
            $table->string('unit');
            $table->string('qname')->nullable();
            $table->text('namespace')->nullable();
            $table->json('dimensions')->nullable();
            $table->string('sign_rule')->nullable();
            $table->string('status')->default('PENDING');
            $table->string('taxonomy_version')->nullable();
            $table->string('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        $path = base_path('companies houses/Companies_House_Developer_Pack/04_mapping_register.csv');
        if (is_file($path) && ($handle = fopen($path, 'r'))) {
            $header = fgetcsv($handle);
            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) !== count($header)) {
                    continue;
                }
                $data = array_combine($header, $row);
                DB::table('taxonomy_mappings')->insert([
                    'field_code' => $data['field'],
                    'label' => $data['label'],
                    'statement' => $data['statement'],
                    'context_type' => $data['context_type'],
                    'unit' => $data['unit'],
                    'qname' => $data['qname'] ?: null,
                    'namespace' => $data['namespace'] ?: null,
                    'dimensions' => $data['dimensions'] ? json_encode($data['dimensions']) : null,
                    'sign_rule' => $data['sign_rule'] ?: null,
                    'status' => $data['status'] ?: 'PENDING',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            fclose($handle);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('taxonomy_mappings');
    }
};
