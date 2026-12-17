<?php

namespace App\Services;

use App\Models\FilingDraft;
use DOMDocument;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AccountsPackageService
{
    private const GOVTALK_NAMESPACE = 'http://www.govtalk.gov.uk/CM/envelope';

    private const COMPANIES_HOUSE_NAMESPACE = 'http://xmlgw.companieshouse.gov.uk/Header';

    public function build(FilingDraft $draft): string
    {
        if (! app(FilingSnapshotService::class)->verify($draft)) {
            throw new RuntimeException('Approved snapshot is missing or its SHA-256 integrity check failed.');
        }
        if (! $draft->ixbrl_path || ! Storage::disk('local')->exists($draft->ixbrl_path)) {
            throw new RuntimeException('Generated iXBRL file is missing.');
        }
        if (! data_get($draft->ixbrl_validation, 'passed')) {
            throw new RuntimeException('A passing Arelle validation result is required before XML envelope preparation.');
        }
        $ixbrlAbsolutePath = Storage::disk('local')->path($draft->ixbrl_path);
        $validatedFileHash = (string) data_get($draft->ixbrl_validation, 'file_sha256');
        if (! $validatedFileHash || ! hash_equals($validatedFileHash, hash_file('sha256', $ixbrlAbsolutePath))) {
            throw new RuntimeException('The iXBRL file changed after Arelle validation. Re-run validation before packaging.');
        }
        if (! $draft->company_auth_code || ! preg_match('/^[A-Za-z0-9]{6,8}$/', $draft->company_auth_code)) {
            throw new RuntimeException('A valid 6-8 character company authentication code must be saved in disclosures.');
        }

        $xmlConfig = config('services.companies_house.xml', []);
        if (($xmlConfig['mode'] ?? 'test') !== 'test' || (string) ($xmlConfig['test_flag'] ?? '') !== '1') {
            throw new RuntimeException('Only the Companies House test XML envelope can be prepared. Production mode is disabled.');
        }

        $presenterId = trim((string) ($xmlConfig['test_presenter_id'] ?? ''));
        $authValue = strtolower(trim((string) ($xmlConfig['test_auth_value'] ?? '')));
        $email = trim((string) ($xmlConfig['test_email'] ?? ''));
        $packageReference = trim((string) ($xmlConfig['test_package_reference'] ?? '0012'));
        if (! preg_match('/^(?:[0-9]{11}|E[0-9]{10})$/', $presenterId)) {
            throw new RuntimeException('CH_XML_TEST_PRESENTER_ID must be an 11-digit legacy ID or an E followed by 10 digits.');
        }
        if (! preg_match('/^[a-f0-9]{32}$/', $authValue)) {
            throw new RuntimeException('CH_XML_TEST_AUTH_VALUE must be the 32-character lowercase MD5 value supplied for the test presenter.');
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('A valid CH_XML_TEST_EMAIL is required.');
        }
        if ($packageReference !== '0012') {
            throw new RuntimeException('Companies House test submissions must use package reference 0012.');
        }

        if (! preg_match('/^[0-9]{1,12}$/', (string) $draft->company_number)) {
            throw new RuntimeException('Companies House FormSubmission-v2-11 requires a numeric company number for this England and Wales workflow.');
        }
        if (mb_strlen((string) $draft->company_name) < 3 || mb_strlen((string) $draft->company_name) > 160) {
            throw new RuntimeException('Company name must be between 3 and 160 characters for FormSubmission-v2-11.');
        }

        $schemaPath = $xmlConfig['form_submission_schema'] ?? null;
        if (! $schemaPath || ! is_file($schemaPath)) {
            throw new RuntimeException('The FormSubmission-v2-11 XSD is missing. XML packaging is blocked until the schema is installed.');
        }

        $ixbrl = Storage::disk('local')->get($draft->ixbrl_path);
        if (strlen(base64_encode($ixbrl)) > 30000000) {
            throw new RuntimeException('The base64-encoded iXBRL attachment exceeds the FormSubmission-v2-11 XSD maximum length.');
        }

        do {
            $submissionNumber = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (FilingDraft::where('gateway_submission_number', $submissionNumber)->exists());
        do {
            $transactionId = strtoupper(substr(hash('sha256', uniqid((string) mt_rand(), true)), 0, 24));
        } while (FilingDraft::where('gateway_transaction_id', $transactionId)->exists());

        $formSubmission = $this->buildFormSubmission($draft, $ixbrl, $submissionNumber, $packageReference, $xmlConfig);
        $this->validateFormSubmission($formSubmission, $schemaPath);
        $envelope = $this->buildGovTalkEnvelope($formSubmission, $presenterId, $authValue, $email, $transactionId);
        $this->validateGovTalkEnvelope($envelope, $xmlConfig['envelope_schema'] ?? null);

        $relative = 'filings/'.$draft->id.'/govtalk-accounts-'.$submissionNumber.'.xml';
        Storage::disk('local')->put($relative, $envelope);
        $draft->forceFill([
            'package_path' => $relative,
            'package_hash' => hash('sha256', $envelope),
            'gateway_transaction_id' => $transactionId,
            'gateway_submission_number' => $submissionNumber,
            'prepared_at' => now(),
            'status' => 'xml_payload_prepared',
        ])->save();

        return $relative;
    }

    private function buildFormSubmission(FilingDraft $draft, string $ixbrl, string $submissionNumber, string $packageReference, array $config): DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $root = $document->createElementNS(self::COMPANIES_HOUSE_NAMESPACE, 'FormSubmission');
        $document->appendChild($root);

        $header = $document->createElementNS(self::COMPANIES_HOUSE_NAMESPACE, 'FormHeader');
        $root->appendChild($header);
        $this->appendText($document, $header, 'CompanyNumber', (string) $draft->company_number);
        $this->appendText($document, $header, 'CompanyType', 'EW');
        $this->appendText($document, $header, 'CompanyName', (string) $draft->company_name);
        $this->appendText($document, $header, 'CompanyAuthenticationCode', (string) $draft->company_auth_code);
        $this->appendText($document, $header, 'PackageReference', $packageReference);
        $this->appendText($document, $header, 'Language', 'EN');
        $this->appendText($document, $header, 'FormIdentifier', 'AA');
        $this->appendText($document, $header, 'SubmissionNumber', $submissionNumber);

        $contactName = trim((string) ($config['test_contact_name'] ?? ''));
        $contactNumber = trim((string) ($config['test_contact_number'] ?? ''));
        if ($contactName !== '' && $contactNumber !== '') {
            $this->appendText($document, $header, 'ContactName', $contactName);
            $this->appendText($document, $header, 'ContactNumber', $contactNumber);
        }

        $signedDate = $draft->director_approval_date?->toDateString()
            ?? data_get($draft->disclosures, 'board_approval_date');
        if (! $signedDate) {
            throw new RuntimeException('A director approval date is required in the FormSubmission.');
        }
        $this->appendText($document, $root, 'DateSigned', $signedDate);
        $root->appendChild($document->createElementNS(self::COMPANIES_HOUSE_NAMESPACE, 'Form'));

        $attachment = $document->createElementNS(self::COMPANIES_HOUSE_NAMESPACE, 'Document');
        $root->appendChild($attachment);
        $this->appendText($document, $attachment, 'Data', base64_encode($ixbrl));
        $this->appendText($document, $attachment, 'Filename', 'accounts.xhtml');
        $this->appendText($document, $attachment, 'ContentType', 'application/xml');
        $this->appendText($document, $attachment, 'Category', 'ACCOUNTS');

        return $document;
    }

    private function validateFormSubmission(DOMDocument $document, string $schemaPath): void
    {
        $this->validateAgainstSchema($document, $schemaPath, 'FormSubmission-v2-11');
    }

    private function validateGovTalkEnvelope(string $xml, ?string $schemaPath): void
    {
        if (! $schemaPath || ! is_file($schemaPath)) {
            throw new RuntimeException('The official GovTalk envelope-v2.0 XSD is missing; envelope packaging is blocked.');
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        if (! $document->loadXML($xml, LIBXML_NONET)) {
            throw new RuntimeException('Generated GovTalk envelope is not well-formed XML.');
        }
        $this->validateAgainstSchema($document, $schemaPath, 'GovTalk envelope-v2.0');
    }

    private function validateAgainstSchema(DOMDocument $document, string $schemaPath, string $label): void
    {
        libxml_use_internal_errors(true);
        $valid = $document->schemaValidate($schemaPath);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        if (! $valid) {
            $messages = array_map(fn ($error) => trim($error->message), $errors);
            throw new RuntimeException($label.' XSD validation failed: '.implode(' | ', $messages));
        }
    }

    private function buildGovTalkEnvelope(DOMDocument $formSubmission, string $presenterId, string $authValue, string $email, string $transactionId): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $root = $document->createElementNS(self::GOVTALK_NAMESPACE, 'GovTalkMessage');
        $document->appendChild($root);
        $this->appendText($document, $root, 'EnvelopeVersion', '2.0');

        $header = $document->createElementNS(self::GOVTALK_NAMESPACE, 'Header');
        $root->appendChild($header);
        $details = $document->createElementNS(self::GOVTALK_NAMESPACE, 'MessageDetails');
        $header->appendChild($details);
        $this->appendText($document, $details, 'Class', 'Accounts');
        $this->appendText($document, $details, 'Qualifier', 'request');
        $this->appendText($document, $details, 'Function', 'submit');
        $this->appendText($document, $details, 'TransactionID', $transactionId);
        $this->appendText($document, $details, 'Transformation', 'XML');
        $this->appendText($document, $details, 'GatewayTest', '1');

        $senderDetails = $document->createElementNS(self::GOVTALK_NAMESPACE, 'SenderDetails');
        $header->appendChild($senderDetails);
        $idAuthentication = $document->createElementNS(self::GOVTALK_NAMESPACE, 'IDAuthentication');
        $senderDetails->appendChild($idAuthentication);
        $this->appendText($document, $idAuthentication, 'SenderID', md5($presenterId));
        $authentication = $document->createElementNS(self::GOVTALK_NAMESPACE, 'Authentication');
        $idAuthentication->appendChild($authentication);
        $this->appendText($document, $authentication, 'Method', 'clear');
        $this->appendText($document, $authentication, 'Value', $authValue);
        $this->appendText($document, $senderDetails, 'EmailAddress', $email);

        $govTalkDetails = $document->createElementNS(self::GOVTALK_NAMESPACE, 'GovTalkDetails');
        $root->appendChild($govTalkDetails);
        $govTalkDetails->appendChild($document->createElementNS(self::GOVTALK_NAMESPACE, 'Keys'));

        $body = $document->createElementNS(self::GOVTALK_NAMESPACE, 'Body');
        $root->appendChild($body);
        $body->appendChild($document->importNode($formSubmission->documentElement, true));

        return $document->saveXML();
    }

    private function appendText(DOMDocument $document, \DOMElement $parent, string $name, string $value): void
    {
        $element = $document->createElementNS($parent->namespaceURI, $name);
        $element->appendChild($document->createTextNode($value));
        $parent->appendChild($element);
    }
}
