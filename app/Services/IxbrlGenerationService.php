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
            throw new RuntimeException('Configure COMPANIES_HOUSE_TAXONOMY_SCHEMA with the exact official schema URI before generating iXBRL.');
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
                || ! in_array($mapping['unit'] ?? null, ['GBP', 'pure'], true)
                || ! empty($mapping['dimensions'])) {
                throw new RuntimeException('Mapping '.$mapping['field_code'].' has not passed QName, sign, context and unit checks.');
            }
            if (isset($prefixes[$match[1]]) && $prefixes[$match[1]] !== $mapping['namespace']) {
                throw new RuntimeException('QName prefix '.$match[1].' maps to multiple namespaces.');
            }
            $prefixes[$match[1]] = $mapping['namespace'];
            $taxonomyVersions[] = $mapping['taxonomy_version'] ?? null;
        }
        if (count(array_unique($taxonomyVersions)) !== 1 || in_array(null, $taxonomyVersions, true)) {
            throw new RuntimeException('All approved mappings must use the same confirmed taxonomy version.');
        }

        $namespaceAttrs = ' xmlns="http://www.w3.org/1999/xhtml" xmlns:ix="http://www.xbrl.org/2013/inlineXBRL" xmlns:xbrli="http://www.xbrl.org/2003/instance" xmlns:link="http://www.xbrl.org/2003/linkbase" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:iso4217="http://www.xbrl.org/2003/iso4217"';
        foreach ($prefixes as $prefix => $namespace) {
            $namespaceAttrs .= ' xmlns:'.e($prefix).'="'.e($namespace).'"';
        }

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
                $context = $mapping['context_type'] === 'instant'
                    ? ($period === 'current_year' ? 'current_instant' : 'previous_instant')
                    : ($period === 'current_year' ? 'current_duration' : 'previous_duration');
                $unit = $mapping['unit'] === 'pure' ? 'pure' : 'GBP';
                $number = (int) $value;
                $negative = $mapping['sign_rule'] === 'negative'
                    ? $number > 0
                    : ($mapping['sign_rule'] === 'as_reported' && $number < 0);
                $sign = $negative ? ' sign="-"' : '';
                $facts .= '<ix:nonFraction name="'.e($mapping['qname']).'" contextRef="'.$context.'" unitRef="'.$unit.'" decimals="0"'.$sign.'>'.abs($number).'</ix:nonFraction>';
            }
        }

        $company = $snapshot['company'];
        $header = '<ix:header><ix:references><link:schemaRef xlink:type="simple" xlink:href="'.e($schemaRef).'" /></ix:references><ix:resources>'
            .$this->contexts($snapshot)
            .'<xbrli:unit id="GBP"><xbrli:measure>iso4217:GBP</xbrli:measure></xbrli:unit>'
            .'<xbrli:unit id="pure"><xbrli:measure>xbrli:pure</xbrli:measure></xbrli:unit>'
            .'</ix:resources></ix:header>';
        $body = '<h1>'.e($company['name']).'</h1><p>Company number: '.e($company['number']).'</p>'
            .'<p>Development draft. Narrative statutory disclosure tagging and visual rendering require further review.</p>'.$facts;
        $html = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<html'.$namespaceAttrs.'><head><title>Micro-entity accounts draft</title><meta charset="UTF-8" /></head><body>'.$header.$body.'</body></html>';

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

    private function contexts(array $snapshot): string
    {
        $company = e($snapshot['company']['number']);
        $start = e($snapshot['period']['start']);
        $end = e($snapshot['period']['end']);
        $priorStart = e(data_get($snapshot, 'disclosures.comparative_period_start'));
        $priorEnd = e(data_get($snapshot, 'disclosures.comparative_period_end'));
        if (! $priorStart || ! $priorEnd) {
            throw new RuntimeException('Comparative period dates are required for iXBRL contexts.');
        }
        $scheme = 'https://www.gov.uk/government/organisations/companies-house';

        return '<xbrli:context id="current_instant"><xbrli:entity><xbrli:identifier scheme="'.$scheme.'">'.$company.'</xbrli:identifier></xbrli:entity><xbrli:period><xbrli:instant>'.$end.'</xbrli:instant></xbrli:period></xbrli:context>'
            .'<xbrli:context id="previous_instant"><xbrli:entity><xbrli:identifier scheme="'.$scheme.'">'.$company.'</xbrli:identifier></xbrli:entity><xbrli:period><xbrli:instant>'.$priorEnd.'</xbrli:instant></xbrli:period></xbrli:context>'
            .'<xbrli:context id="current_duration"><xbrli:entity><xbrli:identifier scheme="'.$scheme.'">'.$company.'</xbrli:identifier></xbrli:entity><xbrli:period><xbrli:startDate>'.$start.'</xbrli:startDate><xbrli:endDate>'.$end.'</xbrli:endDate></xbrli:period></xbrli:context>'
            .'<xbrli:context id="previous_duration"><xbrli:entity><xbrli:identifier scheme="'.$scheme.'">'.$company.'</xbrli:identifier></xbrli:entity><xbrli:period><xbrli:startDate>'.$priorStart.'</xbrli:startDate><xbrli:endDate>'.$priorEnd.'</xbrli:endDate></xbrli:period></xbrli:context>';
    }
}
