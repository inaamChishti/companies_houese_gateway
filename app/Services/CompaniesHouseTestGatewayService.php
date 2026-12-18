<?php

namespace App\Services;

use App\Models\FilingDraft;
use App\Models\FilingSubmission;
use App\Models\FilingSubmissionEvent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CompaniesHouseTestGatewayService
{
    public function submit(FilingDraft $draft, User $user): FilingSubmission
    {
        if (! (bool) config('services.companies_house.xml.allow_test_submission', false)) {
            throw new RuntimeException('Companies House test transmission is disabled. Enable it only after explicit approval; package preparation and local polling tests remain available.');
        }
        if (! app(FilingSnapshotService::class)->verify($draft)) {
            throw new RuntimeException('A verified approved snapshot is required before test submission.');
        }
        if (! $draft->package_path || ! $draft->package_hash || ! Storage::disk('local')->exists($draft->package_path)) {
            throw new RuntimeException('Build and validate the test XML package before submission.');
        }

        $path = Storage::disk('local')->path($draft->package_path);
        if (! hash_equals($draft->package_hash, hash_file('sha256', $path))) {
            throw new RuntimeException('The XML package integrity check failed. Rebuild the package before submission.');
        }

        $xml = Storage::disk('local')->get($draft->package_path);
        $document = new \DOMDocument;
        if (! $document->loadXML($xml, LIBXML_NONET) || $document->doctype !== null) {
            throw new RuntimeException('The saved XML package is not safe, well-formed XML. Document type declarations are not permitted.');
        }
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('gt', 'http://www.govtalk.gov.uk/CM/envelope');
        $testFlag = trim((string) $xpath->evaluate('string(//gt:GatewayTest)'));
        $packageReference = trim((string) $xpath->evaluate('string(//*[local-name()="PackageReference"])'));
        $envelopeNumber = trim((string) $xpath->evaluate('string(//*[local-name()="SubmissionNumber"])'));
        if ($testFlag !== '1' || $packageReference !== '0012') {
            throw new RuntimeException('Safety check failed: only GatewayTest=1 and PackageReference=0012 can be transmitted.');
        }
        if (! preg_match('/^[0-9]{6}$/', $envelopeNumber) || $envelopeNumber !== $draft->gateway_submission_number) {
            throw new RuntimeException('The envelope submission number is missing or does not match the saved draft.');
        }

        $endpoint = (string) config('services.companies_house.xml.test_url');
        if (! filter_var($endpoint, FILTER_VALIDATE_URL) || ! str_starts_with($endpoint, 'https://')) {
            throw new RuntimeException('A valid HTTPS Companies House test gateway URL is not configured.');
        }

        $key = hash('sha256', $draft->id.'|'.$draft->snapshot_hash.'|'.$draft->package_hash.'|companies-house-test');
        $existing = FilingSubmission::where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        $submission = FilingSubmission::create([
            'filing_draft_id' => $draft->id,
            'user_id' => $user->id,
            'mode' => 'companies_house_test',
            'status' => 'submitting',
            'idempotency_key' => $key,
            'submission_reference' => 'CH-TEST-'.$envelopeNumber,
            'gateway_transaction_id' => $draft->gateway_transaction_id,
            'request_metadata' => [
                'package_hash' => $draft->package_hash,
                'snapshot_hash' => $draft->snapshot_hash,
                'submission_number' => $envelopeNumber,
                'test_flag' => '1',
                'package_reference' => '0012',
                'endpoint' => $endpoint,
            ],
            'response_metadata' => ['message' => 'Request transmission started; do not resend if the connection outcome is unknown.'],
            'submitted_at' => now(),
        ]);

        FilingSubmissionEvent::create([
            'filing_submission_id' => $submission->id,
            'user_id' => $user->id,
            'from_status' => null,
            'to_status' => 'submitting',
            'message' => 'Official Companies House test gateway request started.',
            'metadata' => ['test_flag' => '1', 'submission_number' => $envelopeNumber],
        ]);

        try {
            $response = Http::withHeaders(['Content-Type' => 'text/xml; charset=UTF-8', 'Accept' => 'text/xml'])
                ->connectTimeout(15)
                ->timeout(90)
                ->withBody($xml, 'text/xml; charset=UTF-8')
                ->post($endpoint);
        } catch (\Throwable $exception) {
            $submission->forceFill([
                'status' => 'unknown',
                'failure_reason' => 'Connection outcome unknown. Check the Companies House test account before attempting any further submission.',
                'response_metadata' => ['transport_error' => class_basename($exception), 'outcome' => 'unknown'],
            ])->save();

            FilingSubmissionEvent::create([
                'filing_submission_id' => $submission->id,
                'user_id' => $user->id,
                'from_status' => 'submitting',
                'to_status' => 'unknown',
                'message' => 'No definitive gateway response received. Do not retry this envelope automatically.',
                'metadata' => ['outcome' => 'unknown'],
            ]);

            return $submission->refresh();
        }

        $responseXml = $response->body();
        $responseDoc = new \DOMDocument;
        $parsed = $responseDoc->loadXML($responseXml, LIBXML_NONET) && $responseDoc->doctype === null;
        $errors = [];
        $qualifier = null;
        $gatewayTimestamp = null;

        if ($parsed) {
            $responseXpath = new \DOMXPath($responseDoc);
            $responseXpath->registerNamespace('gt', 'http://www.govtalk.gov.uk/CM/envelope');
            $root = $responseDoc->documentElement;
            $bodyNodes = $responseXpath->query('/gt:GovTalkMessage/gt:Body');
            $parsed = $root !== null
                && $root->localName === 'GovTalkMessage'
                && $root->namespaceURI === 'http://www.govtalk.gov.uk/CM/envelope'
                && $bodyNodes->length <= 1;
            if ($parsed) {
                $qualifier = trim((string) $responseXpath->evaluate('string(/gt:GovTalkMessage/gt:Header/gt:MessageDetails/gt:Qualifier)')) ?: null;
                $gatewayTimestamp = trim((string) $responseXpath->evaluate('string(/gt:GovTalkMessage/gt:Header/gt:MessageDetails/gt:GatewayTimestamp)')) ?: null;
                foreach ($responseXpath->query('/gt:GovTalkMessage/gt:Body/gt:GovTalkErrors/gt:Error') as $error) {
                    $errors[] = [
                        'raised_by' => trim((string) $responseXpath->evaluate('string(gt:RaisedBy)', $error)),
                        'number' => trim((string) $responseXpath->evaluate('string(gt:Number)', $error)),
                        'type' => trim((string) $responseXpath->evaluate('string(gt:Type)', $error)),
                        'text' => trim((string) $responseXpath->evaluate('string(gt:Text)', $error)),
                    ];
                }
            }
        }

        $hasGatewayErrors = count($errors) > 0;
        $nextStatus = ! $response->successful() || ! $parsed
            ? 'unknown'
            : ($hasGatewayErrors ? 'rejected' : (in_array($qualifier, ['acknowledgement', 'response'], true) ? 'pending_review' : 'unknown'));
        $summary = [
            'http_status' => $response->status(),
            'qualifier' => $qualifier,
            'gateway_timestamp' => $gatewayTimestamp,
            'errors' => $errors,
            'response_xml_sha256' => hash('sha256', $responseXml),
            'response_parsed' => $parsed,
            'note' => $nextStatus === 'pending_review'
                ? 'Gateway response received. Test attachment submissions remain subject to Companies House manual review; this is not production acceptance.'
                : null,
        ];

        $submission->forceFill([
            'status' => $nextStatus,
            'response_metadata' => $summary,
            'failure_reason' => $hasGatewayErrors ? implode('; ', array_column($errors, 'text')) : null,
            'last_polled_at' => now(),
            'completed_at' => in_array($nextStatus, ['rejected'], true) ? now() : null,
        ])->save();

        FilingSubmissionEvent::create([
            'filing_submission_id' => $submission->id,
            'user_id' => $user->id,
            'from_status' => 'submitting',
            'to_status' => $nextStatus,
            'message' => $nextStatus === 'pending_review'
                ? 'Companies House test gateway response received; manual review may still be required.'
                : ($hasGatewayErrors ? 'Companies House test gateway returned an error.' : 'Gateway response could not be conclusively classified.'),
            'metadata' => $summary,
        ]);

        return $submission->refresh();
    }
}
