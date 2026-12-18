<?php

namespace App\Services;

use App\Models\FilingDraft;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Storage;

class IxbrlFactsReconciliationService
{
    private const IX_NS = 'http://www.xbrl.org/2013/inlineXBRL';

    public function reconcile(FilingDraft $draft): array
    {
        if (! app(FilingSnapshotService::class)->verify($draft)) {
            return ['passed' => false, 'errors' => ['Approved snapshot is missing or its integrity hash does not match.'], 'checked_facts' => 0];
        }
        if (! $draft->ixbrl_path || ! Storage::disk('local')->exists($draft->ixbrl_path)) {
            return ['passed' => false, 'errors' => ['Generated iXBRL file is missing.'], 'checked_facts' => 0];
        }

        $xml = Storage::disk('local')->get($draft->ixbrl_path);
        $document = new DOMDocument;
        if (! $document->loadXML($xml, LIBXML_NONET) || $document->doctype !== null) {
            return ['passed' => false, 'errors' => ['Generated iXBRL is not safe, well-formed XML/HTML.'], 'checked_facts' => 0];
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('ix', self::IX_NS);

        $snapshot = $draft->approved_snapshot;
        $mappings = collect($snapshot['taxonomy_mappings'] ?? [])->keyBy('field_code');
        $values = $snapshot['figures'] ?? [];
        foreach (($snapshot['calculated'] ?? []) as $period => $calculated) {
            foreach ($calculated as $field => $value) {
                $values[$field][$period] = $value;
            }
        }

        $facts = [];
        foreach ($xpath->query('//ix:nonFraction') as $fact) {
            $name = $fact->getAttribute('name');
            $context = $fact->getAttribute('contextRef');
            if ($name !== '' && $context !== '') {
                $facts[$name][$context][] = $fact;
            }
        }

        $errors = [];
        $checked = 0;
        foreach ($values as $field => $periodValues) {
            $mapping = $mappings->get($field);
            if (! $mapping || ($mapping['status'] ?? null) !== 'APPROVED') {
                $errors[] = 'No approved mapping is available for extracted fact '.$field.'.';

                continue;
            }

            $qname = (string) ($mapping['qname'] ?? '');
            foreach (['current_year', 'previous_year'] as $period) {
                $expectedRaw = data_get($periodValues, $period);
                if (! is_numeric($expectedRaw)) {
                    $errors[] = 'Snapshot value is missing or non-numeric for '.$field.' '.$period.'.';

                    continue;
                }

                $contextId = $this->contextId($mapping, $period);
                $periodFacts = $facts[$qname][$contextId] ?? [];
                if (count($periodFacts) !== 1) {
                    $errors[] = 'Expected exactly one extracted iXBRL fact for '.$field.' '.$period.'; found '.count($periodFacts).'.';

                    continue;
                }

                $fact = $periodFacts[0];
                $text = trim($fact->textContent);
                if (! preg_match('/^-?\d+(?:\.\d+)?$/', $text)) {
                    $errors[] = 'Extracted iXBRL fact is not a plain numeric value for '.$field.' '.$period.'.';

                    continue;
                }

                $actual = (float) $text;
                if ($fact->getAttribute('sign') === '-') {
                    $actual = -abs($actual);
                }
                $raw = (float) $expectedRaw;
                $expected = match ($mapping['sign_rule'] ?? 'positive') {
                    'negative' => $raw == 0.0 ? 0.0 : -abs($raw),
                    'as_reported' => $raw,
                    default => abs($raw),
                };

                $checked++;
                if (abs($actual - $expected) > 0.000001) {
                    $errors[] = 'Extracted value mismatch for '.$field.' '.$period.': expected '.$expected.', found '.$actual.'.';
                }
            }
        }

        $guaranteeMapping = $mappings->get('disclosure_director_guarantees_paid_amount');
        if (! $guaranteeMapping || ($guaranteeMapping['status'] ?? null) !== 'APPROVED') {
            $errors[] = 'Approved mapping is missing for directors guarantee amounts paid or incurred.';
        } else {
            foreach (['current_year' => 'director_guarantees_paid_amount', 'previous_year' => 'director_guarantees_paid_amount_previous'] as $period => $field) {
                $expected = data_get($snapshot, 'disclosures.'.$field);
                $contextId = $this->contextId($guaranteeMapping, $period);
                $periodFacts = $facts[$guaranteeMapping['qname']][$contextId] ?? [];
                if (! is_numeric($expected) || count($periodFacts) !== 1
                    || ! preg_match('/^\\d+$/', trim((string) ($periodFacts[0]->textContent ?? '')))) {
                    $errors[] = 'Directors guarantee amount fact is missing or invalid for '.$period.'.';

                    continue;
                }
                if ((int) trim($periodFacts[0]->textContent) !== (int) $expected) {
                    $errors[] = 'Directors guarantee amount does not match the approved snapshot for '.$period.'.';
                } else {
                    $checked++;
                }
            }
        }

        foreach (['company_name' => $snapshot['company']['name'] ?? '', 'company_number' => $snapshot['company']['number'] ?? ''] as $field => $expected) {
            $mapping = $mappings->get($field);
            if (! $mapping || ($mapping['status'] ?? null) !== 'APPROVED') {
                $errors[] = 'Approved identity mapping is missing for '.$field.'.';

                continue;
            }

            $matches = [];
            foreach ($xpath->query('//ix:nonNumeric') as $fact) {
                if ($fact->getAttribute('name') === ($mapping['qname'] ?? '')
                    && $fact->getAttribute('contextRef') === $this->contextId($mapping, 'current_year')) {
                    $matches[] = trim($fact->textContent);
                }
            }
            if (count($matches) !== 1 || $matches[0] !== (string) $expected) {
                $errors[] = 'Extracted company identity fact does not match the approved snapshot for '.$field.'.';
            } else {
                $checked++;
            }
        }

        return [
            'passed' => $errors === [],
            'checked_facts' => $checked,
            'errors' => $errors,
            'file_sha256' => hash('sha256', $xml),
            'reconciled_at' => now()->toISOString(),
        ];
    }

    private function contextId(array $mapping, string $period): string
    {
        $prefix = $period === 'current_year' ? 'current' : 'previous';
        $type = ($mapping['context_type'] ?? 'duration') === 'instant' ? 'instant' : 'duration';
        $dimensions = $this->normaliseDimensions($mapping['dimensions'] ?? null);
        if ($dimensions === []) {
            return $prefix.'_'.$type;
        }

        return $prefix.'_'.$type.'_d'.substr(hash('sha256', json_encode($dimensions, JSON_UNESCAPED_SLASHES)), 0, 12);
    }

    private function normaliseDimensions(mixed $dimensions): array
    {
        if (! is_array($dimensions) || $dimensions === []) {
            return [];
        }
        if (isset($dimensions['dimension'], $dimensions['member'])) {
            return [$dimensions];
        }

        return array_values($dimensions);
    }
}
