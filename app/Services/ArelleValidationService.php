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

        $reconciliation = app(IxbrlFactsReconciliationService::class)->reconcile($draft);
        if (! $reconciliation['passed']) {
            $validation = [
                'passed' => false,
                'engine' => 'fact-reconciliation',
                'reconciliation' => $reconciliation,
                'errors' => ['Extracted iXBRL facts do not reconcile to the immutable approved snapshot.'],
                'validated_at' => now()->toISOString(),
                'file_sha256' => $reconciliation['file_sha256'] ?? null,
            ];
            $draft->forceFill(['ixbrl_validation' => $validation])->save();

            return $validation;
        }

        $binary = config('services.arelle.binary');
        if (! $binary || (! str_ends_with(strtolower($binary), '.py') && ! is_file($binary))) {
            $validation = ['passed' => false, 'engine' => 'not-installed', 'errors' => ['Arelle CLI is not installed or ARELLE_BINARY does not point to an executable.']];
        } else {
            $path = Storage::disk('local')->path($draft->ixbrl_path);
            $hash = hash_file('sha256', $path);
            $logRelative = 'filings/'.$draft->id.'/arelle-'.$hash.'.log';
            $logPath = Storage::disk('local')->path($logRelative);
            try {
                $result = Process::timeout((int) config('services.arelle.timeout', 180))->run([
                    $binary,
                    '--file', $path,
                    '--validate',
                    '--logFile', $logPath,
                    '--logFileMode', 'w',
                ]);
                $log = is_file($logPath) ? file_get_contents($logPath) : '';
                $output = trim($result->output().' '.$result->errorOutput().' '.$log);
                $lines = preg_split('/\R/', $output) ?: [];
                $hasErrors = collect($lines)->contains(fn ($line) => str_starts_with($line, '[')
                    && ! str_starts_with(strtolower($line), '[info]')
                    && ! str_contains(strtolower($line), 'warning'));
                $passed = $result->successful() && ! $hasErrors;
                $validation = [
                    'passed' => $passed,
                    'engine' => 'Arelle CLI',
                    'version' => $this->version($binary),
                    'exit_code' => $result->exitCode(),
                    'output' => mb_substr($output, 0, 20000),
                    'errors' => $passed ? [] : ['Arelle returned a non-zero exit code or reported validation errors. Inspect the captured output.'],
                    'validated_at' => now()->toISOString(),
                    'file_sha256' => $hash,
                    'log_path' => $logRelative,
                ];
            } catch (\Throwable $exception) {
                $validation = [
                    'passed' => false,
                    'engine' => 'Arelle CLI',
                    'errors' => ['Arelle execution failed: '.mb_substr($exception->getMessage(), 0, 1000)],
                    'validated_at' => now()->toISOString(),
                    'file_sha256' => $hash,
                ];
            }
        }
        $validation['reconciliation'] = $reconciliation;
        $draft->forceFill(['ixbrl_validation' => $validation])->save();

        return $validation;
    }

    private function version(string $binary): ?string
    {
        try {
            $result = Process::timeout(15)->run([$binary, '--version']);

            return $result->successful() ? trim($result->output().' '.$result->errorOutput()) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
