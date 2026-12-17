<?php

namespace App\Services;

use App\Models\FilingDraft;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class IxbrlGenerationService
{
    public function generate(FilingDraft $draft): string
    {
        if (! app(FilingSnapshotService::class)->verify($draft)) {
            throw new RuntimeException('Approved snapshot is missing or its SHA-256 integrity check failed.');
        }

        $snapshot = $draft->approved_snapshot;
        $mappings = collect($snapshot['taxonomy_mappings'] ?? [])->keyBy('field_code');
        if ($mappings->isEmpty()) {
            throw new RuntimeException('Snapshot contains no approved taxonomy mapping register.');
        }

        $schemaRef = config('services.companies_house.taxonomy_schema');
        if (! filled($schemaRef)) {
            throw new RuntimeException('Configure COMPANIES_HOUSE_TAXONOMY_SCHEMA with the Companies House accepted FRS 102 entry point.');
        }

        $values = $snapshot['figures'] ?? [];
        foreach (($snapshot['calculated'] ?? []) as $period => $calculated) {
            foreach ($calculated as $field => $value) {
                $values[$field][$period] = $value;
            }
        }

        $prefixes = [];
        $taxonomyVersions = [];
        foreach ($mappings as $mapping) {
            if (($mapping['status'] ?? null) !== 'APPROVED'
                || ! preg_match('/^([A-Za-z_][A-Za-z0-9_.-]*):([A-Za-z_][A-Za-z0-9_.-]*)$/', (string) ($mapping['qname'] ?? ''), $match)
                || ! in_array($mapping['sign_rule'] ?? null, ['positive', 'negative', 'as_reported'], true)
                || ! in_array($mapping['context_type'] ?? null, ['instant', 'duration'], true)
                || ! in_array($mapping['unit'] ?? null, ['GBP', 'pure'], true)) {
                throw new RuntimeException('Mapping '.$mapping['field_code'].' has not passed QName, sign, context and unit checks.');
            }

            $this->addPrefix($prefixes, $match[1], $mapping['namespace'] ?? null);
            foreach ($this->normaliseDimensions($mapping['dimensions'] ?? null) as $dimension) {
                foreach (['dimension', 'member'] as $part) {
                    if (! preg_match('/^([A-Za-z_][A-Za-z0-9_.-]*):([A-Za-z_][A-Za-z0-9_.-]*)$/', (string) ($dimension[$part] ?? ''), $dimensionMatch)) {
                        throw new RuntimeException('Invalid '.$part.' QName in mapping '.$mapping['field_code'].'.');
                    }
                    $this->addPrefix($prefixes, $dimensionMatch[1], $dimension['namespace'] ?? $mapping['namespace'] ?? null);
                }
            }
            $taxonomyVersions[] = $mapping['taxonomy_version'] ?? null;
        }

        if (count(array_unique($taxonomyVersions)) !== 1 || in_array(null, $taxonomyVersions, true)) {
            throw new RuntimeException('All approved mappings must use the same confirmed taxonomy version.');
        }

        $identityNameMapping = $mappings->get('company_name');
        $identityNumberMapping = $mappings->get('company_number');
        foreach (['company_name' => $identityNameMapping, 'company_number' => $identityNumberMapping] as $identityField => $mapping) {
            if (! $mapping || ($mapping['status'] ?? null) !== 'APPROVED'
                || ! in_array($mapping['context_type'] ?? null, ['instant', 'duration'], true)) {
                throw new RuntimeException('Approved taxonomy mapping is required for '.$identityField.'.');
            }
        }

        $namespaceAttrs = ' xmlns="http://www.w3.org/1999/xhtml" xmlns:ix="http://www.xbrl.org/2013/inlineXBRL" xmlns:xbrli="http://www.xbrl.org/2003/instance" xmlns:xbrldi="http://xbrl.org/2006/xbrldi" xmlns:link="http://www.xbrl.org/2003/linkbase" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:iso4217="http://www.xbrl.org/2003/iso4217"';
        foreach ($prefixes as $prefix => $namespace) {
            $namespaceAttrs .= ' xmlns:'.e($prefix).'="'.e($namespace).'"';
        }

        $company = $snapshot['company'];
        $nameContext = $this->contextId($identityNameMapping, 'current_year');
        $numberContext = $this->contextId($identityNumberMapping, 'current_year');
        $facts = '';

        foreach ($values as $field => $periodValues) {
            $mapping = $mappings->get($field);
            if (! $mapping) {
                throw new RuntimeException('No approved taxonomy mapping exists for '.$field.'.');
            }

            foreach (['current_year', 'previous_year'] as $period) {
                $value = data_get($periodValues, $period);
                if (! is_numeric($value)) {
                    throw new RuntimeException('Missing numeric '.$period.' value for '.$field.'.');
                }

                $context = $this->contextId($mapping, $period);
                $unit = $mapping['unit'] === 'pure' ? 'pure' : 'GBP';
                $number = (int) $value;
                $negative = match ($mapping['sign_rule']) {
                    'negative' => $number !== 0,
                    'as_reported' => $number < 0,
                    default => false,
                };
                $sign = $negative ? ' sign="-"' : '';
                $label = ucwords(str_replace('_', ' ', $field));
                $periodLabel = $period === 'current_year' ? 'Current year' : 'Previous year';
                $facts .= '<p><strong>'.e($label).' ('.e($periodLabel).'):</strong> <ix:nonFraction name="'.e($mapping['qname']).'" contextRef="'.$context.'" unitRef="'.$unit.'" decimals="0"'.$sign.'>'.abs($number).'</ix:nonFraction></p>';
            }
        }

        $narrativeHtml = '';
        $narrativeFields = [
            'disclosure_off_balance_sheet' => ['off_balance_sheet', 'Off-balance-sheet arrangements'],
            'disclosure_going_concern_restating_matters' => ['going_concern_restating_matters', 'Going concern and critical estimates'],
            'disclosure_director_guarantees' => ['director_guarantees', 'Directors&#39; guarantees'],
        ];
        foreach ($narrativeFields as $mappingCode => [$disclosureKey, $heading]) {
            $mapping = $mappings->get($mappingCode);
            $narrative = trim((string) data_get($snapshot, 'disclosures.'.$disclosureKey, ''));
            if ($narrative === '') {
                continue;
            }
            if (! $mapping || ($mapping['status'] ?? null) !== 'APPROVED'
                || ($mapping['context_type'] ?? null) !== 'duration'
                || ($mapping['unit'] ?? null) !== 'pure'
                || ! preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*:[A-Za-z_][A-Za-z0-9_.-]*$/', (string) ($mapping['qname'] ?? ''))) {
                throw new RuntimeException('Narrative disclosure mapping '.$mappingCode.' must be technically complete and accountant-approved before tagging.');
            }
            $context = $this->contextId($mapping, 'current_year');
            $narrativeHtml .= '<div class="disclosure"><h2>'.e($heading).'</h2><p><ix:nonNumeric name="'.e($mapping['qname']).'" contextRef="'.$context.'">'.e($narrative).'</ix:nonNumeric></p></div>';
        }

        $header = '<ix:header><ix:references><link:schemaRef xlink:type="simple" xlink:href="'.e($schemaRef).'" /></ix:references><ix:resources>'
            .$this->contexts($snapshot, $mappings)
            .'<xbrli:unit id="GBP"><xbrli:measure>iso4217:GBP</xbrli:measure></xbrli:unit>'
            .'<xbrli:unit id="pure"><xbrli:measure>xbrli:pure</xbrli:measure></xbrli:unit>'
            .'</ix:resources></ix:header>';

        $body = '<div style="display:none">'.$header.'</div><div class="accounts-document"><h1><ix:nonNumeric name="'.e($identityNameMapping['qname']).'" contextRef="'.$nameContext.'">'.e($company['name']).'</ix:nonNumeric></h1>'
            .'<p>Company number: <ix:nonNumeric name="'.e($identityNumberMapping['qname']).'" contextRef="'.$numberContext.'">'.e($company['number']).'</ix:nonNumeric></p>'
            .'<p>Current period: '.e($snapshot['period']['start']).' to '.e($snapshot['period']['end']).'</p>'
            .'<p>Comparative period: '.e(data_get($snapshot, 'disclosures.comparative_period_start')).' to '.e(data_get($snapshot, 'disclosures.comparative_period_end')).'</p>'
            .'<h2>Financial statements</h2>'.$facts.$narrativeHtml.'</div>';

        $html = '<?xml version="1.0"?>'."\n"
            .'<html'.$namespaceAttrs.'><head><title>Micro-entity accounts draft</title><meta http-equiv="Content-Type" content="text/html; charset=UTF-8" /></head><body>'.$body.'</body></html>';

        $relative = 'filings/'.$draft->id.'/accounts-'.$draft->snapshot_hash.'.xhtml';
        Storage::disk('local')->put($relative, $html);
        $draft->forceFill([
            'ixbrl_path' => $relative,
            'ixbrl_validation' => null,
            'package_path' => null,
            'package_hash' => null,
            'prepared_at' => null,
            'status' => 'ixbrl_generated',
        ])->save();

        return $relative;
    }

    private function addPrefix(array &$prefixes, string $prefix, ?string $namespace): void
    {
        if (! filled($namespace)) {
            throw new RuntimeException('No namespace URI supplied for QName prefix '.$prefix.'.');
        }
        if (isset($prefixes[$prefix]) && $prefixes[$prefix] !== $namespace) {
            throw new RuntimeException('QName prefix '.$prefix.' maps to multiple namespaces.');
        }
        $prefixes[$prefix] = $namespace;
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

    private function contextId(array $mapping, string $period): string
    {
        $prefix = $period === 'current_year' ? 'current' : 'previous';
        $type = $mapping['context_type'] === 'instant' ? 'instant' : 'duration';
        $dimensions = $this->normaliseDimensions($mapping['dimensions'] ?? null);
        if ($dimensions === []) {
            return $prefix.'_'.$type;
        }

        return $prefix.'_'.$type.'_d'.substr(hash('sha256', json_encode($dimensions, JSON_UNESCAPED_SLASHES)), 0, 12);
    }

    private function contexts(array $snapshot, $mappings): string
    {
        $company = e($snapshot['company']['number']);
        $start = e($snapshot['period']['start']);
        $end = e($snapshot['period']['end']);
        $priorStart = e(data_get($snapshot, 'disclosures.comparative_period_start'));
        $priorEnd = e(data_get($snapshot, 'disclosures.comparative_period_end'));
        if (! $priorStart || ! $priorEnd) {
            throw new RuntimeException('Comparative period dates are required for iXBRL contexts.');
        }

        $scheme = 'http://www.companieshouse.gov.uk/';
        $periods = [
            'current_year' => ['start' => $start, 'end' => $end],
            'previous_year' => ['start' => $priorStart, 'end' => $priorEnd],
        ];
        $contexts = [];

        foreach ($mappings as $mapping) {
            foreach ($periods as $periodKey => $dates) {
                $id = $this->contextId($mapping, $periodKey);
                if (isset($contexts[$id])) {
                    continue;
                }

                $periodXml = $mapping['context_type'] === 'instant'
                    ? '<xbrli:instant>'.$dates['end'].'</xbrli:instant>'
                    : '<xbrli:startDate>'.$dates['start'].'</xbrli:startDate><xbrli:endDate>'.$dates['end'].'</xbrli:endDate>';

                $dimensionsXml = '';
                foreach ($this->normaliseDimensions($mapping['dimensions'] ?? null) as $dimension) {
                    $dimensionsXml .= '<xbrldi:explicitMember dimension="'.e($dimension['dimension']).'">'.e($dimension['member']).'</xbrldi:explicitMember>';
                }
                $scenario = $dimensionsXml !== '' ? '<xbrli:scenario>'.$dimensionsXml.'</xbrli:scenario>' : '';

                $contexts[$id] = '<xbrli:context id="'.$id.'"><xbrli:entity><xbrli:identifier scheme="'.$scheme.'">'.$company.'</xbrli:identifier></xbrli:entity><xbrli:period>'.$periodXml.'</xbrli:period>'.$scenario.'</xbrli:context>';
            }
        }

        return implode('', $contexts);
    }
}
