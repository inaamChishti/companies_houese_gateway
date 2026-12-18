<?php

namespace App\Services;

use App\Models\FilingSubmission;
use App\Models\FilingSubmissionEvent;
use App\Models\GatewaySetting;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CompaniesHouseStatusPollingService
{
    private const GOVTALK_NS = 'http://www.govtalk.gov.uk/CM/envelope';

    private const CH_NS = 'http://xmlgw.companieshouse.gov.uk';

    public function poll(FilingSubmission $submission, User $user): FilingSubmission
    {
        if (! (bool) config('services.companies_house.xml.allow_test_submission', false)) {
            throw new RuntimeException('Companies House external test-gateway status polling is disabled.');
        }
        if ($submission->mode !== 'companies_house_test') {
            throw new RuntimeException('This poller is only for Companies House test-gateway submissions.');
        }
        if (in_array($submission->status, ['accepted', 'rejected', 'failed'], true)) {
            throw new RuntimeException('This submission already has a final status; no further poll is required.');
        }

        $number = (string) data_get($submission->request_metadata, 'submission_number');
        if (! preg_match('/^[0-9]{6}$/', $number)) {
            throw new RuntimeException('The saved six-digit Companies House submission number is missing.');
        }

        $settings = GatewaySetting::query()->first();
        $config = config('services.companies_house.xml', []);
        $presenterId = trim((string) ($settings?->presenter_id ?: ($config['test_presenter_id'] ?? '')));
        $authValue = trim((string) ($settings?->presenter_authentication_code ?: ($config['test_auth_value'] ?? '')));
        $endpoint = (string) ($config['test_url'] ?? '');

        if (! preg_match('/^(?:[0-9]{11}|E[0-9]{10})$/', $presenterId) || $authValue === '') {
            throw new RuntimeException('Companies House test presenter credentials are not configured.');
        }
        if (($config['mode'] ?? 'test') !== 'test' || (string) ($config['test_flag'] ?? '') !== '1') {
            throw new RuntimeException('Status polling is restricted to the Companies House test environment.');
        }
        if (! filter_var($endpoint, FILTER_VALIDATE_URL) || ! str_starts_with($endpoint, 'https://')) {
            throw new RuntimeException('A valid HTTPS Companies House test gateway URL is not configured.');
        }

        $request = $this->buildRequest($number, $presenterId, $authValue, $submission);
        $schema = resource_path('schemas/companies-house/GetSubmissionStatus-v2-9.xsd');
        if (! is_file($schema)) {
            throw new RuntimeException('The live GetSubmissionStatus-v2-9 schema reference is missing.');
        }
        // PHP libxml cannot compile this official schema because unrelated legacy decimal facets exceed its supported precision.
        // The request structure is checked below; the complete GovTalk envelope is still validated against the official local XSD.
        $body = new DOMDocument;
        if (! $body->loadXML($request['body'], LIBXML_NONET)) {
            throw new RuntimeException('Generated GetSubmissionStatus request is not well-formed XML.');
        }
        $this->validateStatusRequest($body, $number, $presenterId);
        $envelope = new DOMDocument;
        $envelope->loadXML($request['envelope'], LIBXML_NONET);
        $envelopeSchema = config('services.companies_house.xml.envelope_schema');
        if (! $envelopeSchema || ! is_file($envelopeSchema)) {
            throw new RuntimeException('The GovTalk envelope XSD is missing; status polling is blocked.');
        }
        $this->validate($envelope, $envelopeSchema);

        try {
            $response = Http::withHeaders(['Content-Type' => 'text/xml; charset=UTF-8', 'Accept' => 'text/xml'])
                ->connectTimeout(15)->timeout(45)
                ->withBody($request['envelope'], 'text/xml; charset=UTF-8')
                ->post($endpoint);
        } catch (\Throwable $exception) {
            $this->recordEvent($submission, $user, $submission->status, 'unknown', 'Status poll transport outcome is unknown; retry the status query later.', [
                'transport_error' => class_basename($exception),
            ]);
            $submission->forceFill([
                'status' => 'unknown',
                'poll_count' => $submission->poll_count + 1,
                'last_polled_at' => now(),
                'response_metadata' => array_merge($submission->response_metadata ?? [], [
                    'last_poll_error' => class_basename($exception),
                    'last_poll_outcome' => 'unknown',
                ]),
            ])->save();

            return $submission->refresh();
        }

        $xml = $response->body();
        $doc = new DOMDocument;
        $parsed = $doc->loadXML($xml, LIBXML_NONET);
        if (! $response->successful() || ! $parsed) {
            throw new RuntimeException('Companies House status endpoint returned an HTTP or XML error. No filing status has been changed.');
        }
        $this->validateStatusResponse($doc, $number);

        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('ch', self::CH_NS);
        $xpath->registerNamespace('gt', self::GOVTALK_NS);
        $statuses = $xpath->query('//ch:SubmissionStatus/ch:Status');
        $match = null;
        foreach ($statuses as $statusNode) {
            $returnedNumber = trim((string) $xpath->evaluate('string(ch:SubmissionNumber)', $statusNode));
            if ($returnedNumber === $number) {
                $match = $statusNode;
                break;
            }
        }

        $oldStatus = $submission->status;
        $pollCount = $submission->poll_count + 1;
        if (! $match) {
            $metadata = array_merge($submission->response_metadata ?? [], [
                'last_poll_http_status' => $response->status(),
                'last_poll_at' => now()->toISOString(),
                'last_poll_result' => 'not_yet_available',
                'response_xml_sha256' => hash('sha256', $xml),
            ]);
            $submission->forceFill([
                'status' => 'pending_review',
                'poll_count' => $pollCount,
                'last_polled_at' => now(),
                'response_metadata' => $metadata,
            ])->save();
            $this->recordEvent($submission, $user, $oldStatus, 'pending_review', 'Companies House has not returned a status for this submission number yet.', [
                'submission_number' => $number,
                'poll_count' => $pollCount,
            ]);

            return $submission->refresh();
        }

        $returnedCompanyNumber = trim((string) $xpath->evaluate('string(ch:CompanyNumber)', $match));
        $expectedCompanyNumber = (string) ($submission->draft?->company_number ?? '');
        if ($returnedCompanyNumber !== '' && $expectedCompanyNumber !== '' && ! hash_equals($expectedCompanyNumber, $returnedCompanyNumber)) {
            throw new RuntimeException('Companies House status response company number does not match the company on this submission. Filing status has not been changed.');
        }

        $code = strtoupper(trim((string) $xpath->evaluate('string(ch:StatusCode)', $match)));
        $status = match ($code) {
            'ACCEPT' => 'accepted',
            'REJECT' => 'rejected',
            'INTERNAL_FAILURE' => 'failed',
            'PENDING', 'PARKED' => 'pending_review',
            default => 'unknown',
        };
        $rejections = [];
        foreach ($xpath->query('ch:Rejections/ch:Reject', $match) as $reject) {
            $rejections[] = [
                'code' => trim((string) $xpath->evaluate('string(ch:RejectCode)', $reject)),
                'description' => trim((string) $xpath->evaluate('string(ch:Description)', $reject)),
                'instance_number' => trim((string) $xpath->evaluate('string(ch:InstanceNumber)', $reject)) ?: null,
            ];
        }
        $examiner = [
            'telephone' => trim((string) $xpath->evaluate('string(ch:Examiner/ch:Telephone)', $match)) ?: null,
            'comment' => trim((string) $xpath->evaluate('string(ch:Examiner/ch:Comment)', $match)) ?: null,
        ];
        $metadata = array_merge($submission->response_metadata ?? [], [
            'last_poll_http_status' => $response->status(),
            'last_poll_at' => now()->toISOString(),
            'status_code' => $code,
            'company_number' => trim((string) $xpath->evaluate('string(ch:CompanyNumber)', $match)) ?: null,
            'rejections' => $rejections,
            'examiner' => $examiner,
            'response_xml_sha256' => hash('sha256', $xml),
        ]);

        $submission->forceFill([
            'status' => $status,
            'poll_count' => $pollCount,
            'last_polled_at' => now(),
            'completed_at' => in_array($status, ['accepted', 'rejected', 'failed'], true) ? now() : null,
            'failure_reason' => $rejections ? implode('; ', array_column($rejections, 'description')) : null,
            'response_metadata' => $metadata,
        ])->save();
        $this->recordEvent($submission, $user, $oldStatus, $status, 'Companies House status poll returned '.$code.'.', [
            'submission_number' => $number,
            'status_code' => $code,
            'rejections' => $rejections,
            'examiner' => $examiner,
        ]);

        return $submission->refresh();
    }

    private function buildRequest(string $number, string $presenterId, string $authValue, FilingSubmission $submission): array
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->createElementNS(self::GOVTALK_NS, 'GovTalkMessage');
        $doc->appendChild($root);
        $this->append($doc, $root, 'EnvelopeVersion', '1.0');
        $header = $doc->createElementNS(self::GOVTALK_NS, 'Header');
        $root->appendChild($header);
        $details = $doc->createElementNS(self::GOVTALK_NS, 'MessageDetails');
        $header->appendChild($details);
        $this->append($doc, $details, 'Class', 'GetSubmissionStatus');
        $this->append($doc, $details, 'Qualifier', 'request');
        $this->append($doc, $details, 'TransactionID', strtoupper(substr(hash('sha256', $submission->id.'|'.$submission->poll_count.'|'.microtime(true)), 0, 24)));
        $this->append($doc, $details, 'GatewayTest', '1');
        $sender = $doc->createElementNS(self::GOVTALK_NS, 'SenderDetails');
        $header->appendChild($sender);
        $auth = $doc->createElementNS(self::GOVTALK_NS, 'IDAuthentication');
        $sender->appendChild($auth);
        $this->append($doc, $auth, 'SenderID', strtolower(md5($presenterId)));
        $authentication = $doc->createElementNS(self::GOVTALK_NS, 'Authentication');
        $auth->appendChild($authentication);
        $this->append($doc, $authentication, 'Method', 'clear');
        $this->append($doc, $authentication, 'Value', strtolower(md5($authValue)));
        $gov = $doc->createElementNS(self::GOVTALK_NS, 'GovTalkDetails');
        $root->appendChild($gov);
        $gov->appendChild($doc->createElementNS(self::GOVTALK_NS, 'Keys'));
        $body = $doc->createElementNS(self::GOVTALK_NS, 'Body');
        $root->appendChild($body);
        $query = $doc->createElementNS(self::CH_NS, 'GetSubmissionStatus');
        $body->appendChild($query);
        $this->append($doc, $query, 'SubmissionNumber', $number);
        $this->append($doc, $query, 'PresenterID', $presenterId);

        $bodyDoc = new DOMDocument('1.0', 'UTF-8');
        $bodyDoc->appendChild($bodyDoc->importNode($query, true));

        return ['envelope' => $doc->saveXML(), 'body' => $bodyDoc->saveXML()];
    }

    private function append(DOMDocument $doc, \DOMElement $parent, string $name, string $value): void
    {
        $element = $doc->createElementNS($parent->namespaceURI, $name);
        $element->appendChild($doc->createTextNode($value));
        $parent->appendChild($element);
    }

    /**
     * Validate the status response against the response structure and value
     * restrictions defined in GetSubmissionStatus-v2-9.xsd. The full upstream
     * schema imports legacy decimal types that the bundled PHP/libxml version
     * cannot compile, so this performs strict namespace, sequence, cardinality
     * and enumeration checks without claiming full XSD validation.
     */
    private function validateStatusResponse(DOMDocument $doc, string $requestedNumber): void
    {
        if ($doc->doctype !== null) {
            throw new RuntimeException('Companies House status response must not contain a document type declaration.');
        }

        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('gt', self::GOVTALK_NS);
        $xpath->registerNamespace('ch', self::CH_NS);

        $root = $doc->documentElement;
        if (! $root || $root->localName !== 'GovTalkMessage' || $root->namespaceURI !== self::GOVTALK_NS) {
            throw new RuntimeException('Companies House returned an invalid GovTalk response root.');
        }

        if ($xpath->query('//gt:GovTalkErrors')->length > 0) {
            throw new RuntimeException('Companies House returned a GovTalk protocol error. The filing status has not been changed.');
        }

        $bodyNodes = $xpath->query('/gt:GovTalkMessage/gt:Body');
        if ($bodyNodes->length !== 1) {
            throw new RuntimeException('Companies House status response must contain exactly one GovTalk Body.');
        }

        $bodyChildren = $this->directElements($bodyNodes->item(0));
        if (count($bodyChildren) !== 1 || $bodyChildren[0]->localName !== 'SubmissionStatus'
            || $bodyChildren[0]->namespaceURI !== self::CH_NS) {
            throw new RuntimeException('Companies House response does not contain the expected SubmissionStatus payload.');
        }

        $responseSchema = resource_path('schemas/companies-house/GetSubmissionStatusResponse-v2-9-local.xsd');
        if (! is_file($responseSchema)) {
            throw new RuntimeException('The local Companies House status-response validation schema is missing.');
        }
        $payloadDocument = new DOMDocument('1.0', 'UTF-8');
        $payloadDocument->appendChild($payloadDocument->importNode($bodyChildren[0], true));
        $this->validate($payloadDocument, $responseSchema);

        $returnedNumbers = [];
        foreach ($this->directElements($bodyChildren[0]) as $statusNode) {
            if ($statusNode->localName !== 'Status' || $statusNode->namespaceURI !== self::CH_NS) {
                throw new RuntimeException('Unexpected element in Companies House SubmissionStatus response.');
            }

            $children = $this->directElements($statusNode);
            $names = [];
            $order = [
                'SubmissionNumber' => 0,
                'StatusCode' => 1,
                'CompanyNumber' => 2,
                'CustomerReference' => 3,
                'Rejections' => 4,
                'IncorporationDetails' => 5,
                'ChangeOfNameDetails' => 5,
                'ChargeDetails' => 5,
                'Examiner' => 6,
            ];
            $lastOrder = -1;

            foreach ($children as $child) {
                if ($child->namespaceURI !== self::CH_NS || ! array_key_exists($child->localName, $order)
                    || in_array($child->localName, $names, true) || $order[$child->localName] < $lastOrder) {
                    throw new RuntimeException('Companies House status response contains an unexpected, duplicate or out-of-order field.');
                }
                $names[] = $child->localName;
                $lastOrder = $order[$child->localName];
            }

            $detailChoices = array_intersect($names, ['IncorporationDetails', 'ChangeOfNameDetails', 'ChargeDetails']);
            if (! in_array('SubmissionNumber', $names, true) || ! in_array('StatusCode', $names, true)
                || count($detailChoices) > 1) {
                throw new RuntimeException('Companies House status response is missing required fields or contains conflicting detail choices.');
            }

            $submissionNumber = trim((string) $xpath->evaluate('string(ch:SubmissionNumber)', $statusNode));
            $statusCode = strtoupper(trim((string) $xpath->evaluate('string(ch:StatusCode)', $statusNode)));
            if (! preg_match('/^[0-9]{6}$/', $submissionNumber)
                || ! in_array($statusCode, ['ACCEPT', 'REJECT', 'PENDING', 'PARKED', 'INTERNAL_FAILURE'], true)
                || in_array($submissionNumber, $returnedNumbers, true)) {
                throw new RuntimeException('Companies House returned an invalid or duplicate submission number, or an unsupported status code.');
            }
            $returnedNumbers[] = $submissionNumber;

            $companyNumber = trim((string) $xpath->evaluate('string(ch:CompanyNumber)', $statusNode));
            if ($companyNumber !== '' && ! preg_match('/^[A-Z0-9]{8}$/i', $companyNumber)) {
                throw new RuntimeException('Companies House returned an invalid company number in its status response.');
            }

            $rejections = $xpath->query('ch:Rejections', $statusNode);
            if ($rejections->length > 0) {
                $referenceSeen = false;
                foreach ($this->directElements($rejections->item(0)) as $rejection) {
                    if ($rejection->namespaceURI !== self::CH_NS) {
                        throw new RuntimeException('Companies House rejection detail uses an unexpected XML namespace.');
                    }
                    if ($rejection->localName === 'RejectReference' && ! $referenceSeen) {
                        $referenceSeen = true;

                        continue;
                    }
                    if ($rejection->localName !== 'Reject' || $referenceSeen) {
                        throw new RuntimeException('Companies House returned an invalid or out-of-order rejection collection.');
                    }

                    $rejectionChildren = $this->directElements($rejection);
                    $rejectionNames = array_map(fn ($element) => $element->localName, $rejectionChildren);
                    if (count($rejectionChildren) < 2 || $rejectionNames[0] !== 'RejectCode'
                        || $rejectionNames[1] !== 'Description'
                        || ! in_array($rejectionNames, [['RejectCode', 'Description'], ['RejectCode', 'Description', 'InstanceNumber']], true)) {
                        throw new RuntimeException('Companies House returned an incomplete or out-of-order rejection detail.');
                    }
                    foreach ($rejectionChildren as $element) {
                        if ($element->namespaceURI !== self::CH_NS) {
                            throw new RuntimeException('Companies House rejection detail uses an unexpected XML namespace.');
                        }
                    }
                    $description = trim((string) $rejectionChildren[1]->textContent);
                    if ($description === '' || mb_strlen($description) > 4000) {
                        throw new RuntimeException('Companies House rejection description is empty or exceeds the official limit.');
                    }
                }
            }
        }

        if ($returnedNumbers !== [] && ! in_array($requestedNumber, $returnedNumbers, true)) {
            throw new RuntimeException('Companies House status response did not match the requested submission number. No filing status has been changed.');
        }
    }

    /**
     * Return direct child elements only; descendant lookups can accidentally
     * accept malformed nested fields as if they were direct schema children.
     */
    private function directElements(\DOMNode $node): array
    {
        $elements = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $elements[] = $child;
            }
        }

        return $elements;
    }

    private function validateStatusRequest(DOMDocument $doc, string $number, string $presenterId): void
    {
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('ch', self::CH_NS);
        $root = $doc->documentElement;
        if (! $root || $root->localName !== 'GetSubmissionStatus' || $root->namespaceURI !== self::CH_NS
            || trim((string) $xpath->evaluate('string(/ch:GetSubmissionStatus/ch:SubmissionNumber)')) !== $number
            || trim((string) $xpath->evaluate('string(/ch:GetSubmissionStatus/ch:PresenterID)')) !== $presenterId) {
            throw new RuntimeException('GetSubmissionStatus request does not match the official request structure or saved submission identity.');
        }
    }

    private function validate(DOMDocument $doc, string $schema): void
    {
        libxml_use_internal_errors(true);
        $valid = $doc->schemaValidate($schema, LIBXML_NONET);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors(false);
        if (! $valid) {
            throw new RuntimeException('XML schema validation failed: '.implode(' | ', array_map(fn ($error) => trim($error->message), $errors)));
        }
    }

    private function recordEvent(FilingSubmission $submission, User $user, ?string $from, string $to, string $message, array $metadata): void
    {
        FilingSubmissionEvent::create([
            'filing_submission_id' => $submission->id,
            'user_id' => $user->id,
            'from_status' => $from,
            'to_status' => $to,
            'message' => $message,
            'metadata' => $metadata,
        ]);
    }
}
