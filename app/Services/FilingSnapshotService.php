<?php

namespace App\Services;

use App\Models\FilingDraft;
use App\Models\FilingSnapshot;
use App\Models\TaxonomyMapping;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FilingSnapshotService
{
    public function create(FilingDraft $draft): array
    {
        return DB::transaction(function () use ($draft) {
            $locked = FilingDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            if ($locked->approved_snapshot || $locked->snapshot_hash || FilingSnapshot::where('filing_draft_id', $locked->id)->exists()) {
                throw new RuntimeException('An approved snapshot already exists. It is immutable; create a new draft for amendments.');
            }
            if (! $locked->director_approved_at || ! $locked->director_approved_by) {
                throw new RuntimeException('Director approval must be recorded before creating the immutable snapshot.');
            }
            $issues = app(FilingReadinessService::class)->check($locked);
            if ($issues) {
                throw new RuntimeException('Filing is not ready: '.implode(' ', $issues));
            }
            $mappingReadiness = app(TaxonomyMappingService::class)->readiness();
            if (! $mappingReadiness['ready']) {
                throw new RuntimeException('Snapshot blocked until all required taxonomy mappings are completed and accountant-approved: '.implode(', ', $mappingReadiness['missing']));
            }

            $version = ((int) $locked->snapshot_version) + 1;
            $taxonomyMappings = TaxonomyMapping::where('status', 'APPROVED')->orderBy('field_code')->get()->map(fn ($mapping) => [
                'field_code' => $mapping->field_code,
                'qname' => $mapping->qname,
                'namespace' => $mapping->namespace,
                'context_type' => $mapping->context_type,
                'unit' => $mapping->unit,
                'fact_type' => $mapping->fact_type,
                'dimensions' => $mapping->dimensions,
                'requires_dimension' => (bool) $mapping->requires_dimension,
                'taxonomy_version' => $mapping->taxonomy_version,
                'sign_rule' => $mapping->sign_rule,
                'status' => $mapping->status,
            ])->all();

            $payload = [
                'schema' => 'companies-house-gateway-filing-snapshot-v1',
                'draft_id' => $locked->id,
                'version' => $version,
                'company' => ['number' => $locked->company_number, 'name' => $locked->company_name, 'status' => $locked->company_status],
                'period' => ['start' => $locked->period_start?->toDateString(), 'end' => $locked->period_end?->toDateString()],
                'figures' => $locked->imported_figures,
                'calculated' => $locked->calculated_figures,
                'taxonomy_mappings' => $taxonomyMappings,
                'disclosures' => $locked->disclosures,
                'director' => [
                    'name' => $locked->director_name,
                    'approval_date' => $locked->director_approval_date?->toDateString(),
                    'approved_by' => $locked->director_approved_by,
                    'approved_at' => $locked->director_approved_at?->toISOString(),
                ],
                'accountant_review' => [
                    'status' => $locked->accountant_review_status,
                    'reviewed_by' => $locked->accountant_reviewed_by,
                    'reviewed_at' => $locked->accountant_reviewed_at?->toISOString(),
                    'notes' => $locked->accountant_review_notes,
                ],
                'created_at' => now()->toISOString(),
            ];
            $hash = $this->hash($payload);

            FilingSnapshot::create([
                'filing_draft_id' => $locked->id,
                'created_by' => auth()->id(),
                'version' => $version,
                'payload' => $payload,
                'sha256' => $hash,
                'created_at' => now(),
            ]);

            $locked->forceFill([
                'approved_snapshot' => $payload,
                'snapshot_hash' => $hash,
                'snapshot_version' => $version,
                'status' => 'approved_snapshot',
            ])->save();

            return ['snapshot' => $payload, 'hash' => $hash, 'version' => $version];
        });
    }

    public function verify(FilingDraft $draft): bool
    {
        if (! is_array($draft->approved_snapshot) || ! filled($draft->snapshot_hash)) {
            return false;
        }

        $calculatedHash = $this->hash($draft->approved_snapshot);
        $record = FilingSnapshot::where('filing_draft_id', $draft->id)
            ->where('version', $draft->snapshot_version)
            ->first();

        return $record !== null
            && hash_equals($draft->snapshot_hash, $calculatedHash)
            && hash_equals($record->sha256, $calculatedHash)
            && $record->payload === $draft->approved_snapshot;
    }

    private function hash(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
