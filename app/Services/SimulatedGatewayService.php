<?php

namespace App\Services;

use App\Models\FilingDraft;
use App\Models\FilingSubmission;
use App\Models\FilingSubmissionEvent;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class SimulatedGatewayService
{
    public function submit(FilingDraft $draft, User $user): FilingSubmission
    {
        if (! app(FilingSnapshotService::class)->verify($draft)) {
            throw new RuntimeException('A valid immutable approved snapshot is required.');
        }
        if (! $draft->package_path || ! $draft->package_hash || ! Storage::disk('local')->exists($draft->package_path)) {
            throw new RuntimeException('A prepared package is required.');
        }
        $actualHash = hash_file('sha256', Storage::disk('local')->path($draft->package_path));
        if (! hash_equals($draft->package_hash, $actualHash)) {
            throw new RuntimeException('Package integrity hash mismatch.');
        }
        if (config('app.env') === 'production' && ! config('services.companies_house.simulation_enabled', false)) {
            throw new RuntimeException('Simulation is disabled in production.');
        }

        $key = hash('sha256', $draft->id.'|'.$draft->snapshot_hash.'|'.$draft->package_hash.'|simulated');
        $existing = FilingSubmission::where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        $submission = FilingSubmission::create([
            'filing_draft_id' => $draft->id,
            'user_id' => $user->id,
            'mode' => 'simulated',
            'status' => 'queued',
            'idempotency_key' => $key,
            'submission_reference' => 'SIM-'.Str::upper(Str::random(12)),
            'request_metadata' => ['package_hash' => $draft->package_hash, 'snapshot_hash' => $draft->snapshot_hash],
            'response_metadata' => ['simulation' => true, 'message' => 'No external network request made.'],
            'submitted_at' => now(),
        ]);

        FilingSubmissionEvent::create([
            'filing_submission_id' => $submission->id,
            'user_id' => $user->id,
            'from_status' => null,
            'to_status' => 'queued',
            'message' => 'Simulated submission queued; no external gateway request was sent.',
            'metadata' => ['simulation' => true],
            'created_at' => now(),
        ]);

        return $submission;
    }

    public function poll(FilingSubmission $submission, ?User $user = null): FilingSubmission
    {
        $from = $submission->status;
        $next = match ($from) {
            'queued' => 'processing',
            'processing' => 'accepted',
            default => $from,
        };

        $submission->forceFill([
            'status' => $next,
            'poll_count' => $submission->poll_count + 1,
            'gateway_transaction_id' => $submission->gateway_transaction_id ?: 'SIM-TXN-'.$submission->id,
            'last_polled_at' => now(),
            'completed_at' => in_array($next, ['accepted', 'rejected', 'failed'], true) ? now() : null,
            'response_metadata' => array_merge($submission->response_metadata ?? [], [
                'simulation' => true,
                'poll_status' => $next,
                'note' => 'Simulated state only; not official Companies House acceptance.',
            ]),
        ])->save();

        FilingSubmissionEvent::create([
            'filing_submission_id' => $submission->id,
            'user_id' => $user?->id,
            'from_status' => $from,
            'to_status' => $next,
            'message' => 'Simulated gateway status poll.',
            'metadata' => ['simulation' => true, 'poll_number' => $submission->poll_count],
            'created_at' => now(),
        ]);

        return $submission->refresh();
    }
}
