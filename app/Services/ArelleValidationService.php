<?php

namespace App\Services;

use App\Models\FilingDraft;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

class ArelleValidationService
{
    public function validate(FilingDraft $draft): array
    {
        if (! app(FilingSnapshotService::class)->verify($draft)) {
            return ['passed' => false, 'engine' => 'not-run', 'errors' => ['Approved snapshot is missing or its integrity hash does not match.']];
        }
        if (! $draft->ixbrl_path || ! Storage::disk('local')->exists($draft->ixbrl_path)) {
            return ['passed' => false, 'engine' => 'not-run', 'errors' => ['Generated iXBRL file is missing.']];
        }

        $binary = config('services.arelle.binary');
        if (! $binary) {
            $validation = ['passed' => false, 'engine' => 'not-installed', 'errors' => ['Arelle is not configured. Install Arelle and set ARELLE_BINARY.']];
        } else {
            $path = Storage::disk('local')->path($draft->ixbrl_path);
            try {
                $result = Process::timeout(120)->run([$binary, '--file', $path, '--validate']);
                $output = trim($result->output().' '.$result->errorOutput());
                $validation = [
                    'passed' => $result->successful(),
                    'engine' => 'Arelle CLI',
                    'exit_code' => $result->exitCode(),
                    'output' => mb_substr($output, 0, 12000),
                    'errors' => $result->successful() ? [] : ['Arelle reported validation failure; inspect the captured output.'],
                    'validated_at' => now()->toISOString(),
                    'file_sha256' => hash_file('sha256', $path),
                ];
            } catch (\Throwable $exception) {
                $validation = ['passed' => false, 'engine' => 'Arelle CLI', 'errors' => ['Arelle execution failed: '.mb_substr($exception->getMessage(), 0, 1000)], 'validated_at' => now()->toISOString()];
            }
        }
        $draft->forceFill(['ixbrl_validation' => $validation])->save();

        return $validation;
    }
}
