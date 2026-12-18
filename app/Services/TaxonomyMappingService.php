<?php

namespace App\Services;

use App\Models\TaxonomyMapping;
use DOMDocument;
use DOMXPath;

class TaxonomyMappingService
{
    public function readiness(): array
    {
        $mappings = TaxonomyMapping::orderBy('field_code')->get();
        $technical = $this->validateTechnicalRegister($mappings->all());
        $unapproved = $mappings->filter(fn ($mapping) => $mapping->status !== 'APPROVED')
            ->pluck('field_code')->values()->all();

        return [
            'total' => $mappings->count(),
            'approved' => $mappings->count() - count($unapproved),
            'unapproved' => $unapproved,
            'technical' => $technical,
            'missing' => array_values(array_unique(array_merge($unapproved, $technical['invalid_fields']))),
            'ready' => $mappings->isNotEmpty() && $unapproved === [] && $technical['valid'],
        ];
    }

    public function validateTechnicalRegister(?array $mappings = null): array
    {
        $mappings ??= TaxonomyMapping::all()->all();
        $root = config('services.companies_house.taxonomy_root');
        if (! $root || ! is_dir($root)) {
            return ['valid' => false, 'checked' => 0, 'invalid_fields' => [], 'errors' => ['Local taxonomy root is not configured or does not exist.']];
        }

        $concepts = [];
        $errors = [];
        foreach (glob(rtrim($root, DIRECTORY_SEPARATOR).'/**/*.xsd') ?: [] as $schemaPath) {
            $this->indexSchema($schemaPath, $concepts, $errors);
        }
        // RecursiveDirectoryIterator is used because glob's ** behaviour differs between platforms.
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (strtolower($file->getExtension()) === 'xsd') {
                $this->indexSchema($file->getPathname(), $concepts, $errors);
            }
        }

        $invalid = [];
        foreach ($mappings as $mapping) {
            $field = is_array($mapping) ? ($mapping['field_code'] ?? 'unknown') : $mapping->field_code;
            $qname = is_array($mapping) ? ($mapping['qname'] ?? null) : $mapping->qname;
            $namespace = is_array($mapping) ? ($mapping['namespace'] ?? null) : $mapping->namespace;
            $dimensions = is_array($mapping) ? ($mapping['dimensions'] ?? []) : ($mapping->dimensions ?? []);
            $requiresDimension = is_array($mapping) ? (bool) ($mapping['requires_dimension'] ?? false) : (bool) ($mapping->requires_dimension ?? false);
            $context = is_array($mapping) ? ($mapping['context_type'] ?? null) : $mapping->context_type;
            $unit = is_array($mapping) ? ($mapping['unit'] ?? null) : $mapping->unit;
            $factType = is_array($mapping) ? ($mapping['fact_type'] ?? 'numeric') : ($mapping->fact_type ?? 'numeric');

            if (! is_string($qname) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*:([A-Za-z_][A-Za-z0-9_.-]*)$/', $qname, $match)
                || ! isset($concepts[$namespace.'|'.$match[1]])) {
                $invalid[] = $field;

                continue;
            }
            $concept = $concepts[$namespace.'|'.$match[1]];
            $conceptType = substr((string) ($concept['type'] ?? ''), strrpos((string) ($concept['type'] ?? ''), ':') + 1);
            $allowedTypes = [
                'numeric' => ['monetaryItemType', 'decimalItemType', 'integerItemType', 'nonNegativeIntegerItemType', 'positiveIntegerItemType', 'nonNegativeDecimalItemType', 'sharesItemType', 'pureItemType'],
                'text' => ['stringItemType', 'normalizedStringItemType', 'tokenItemType'],
                'date' => ['dateItemType'],
                'boolean' => ['booleanItemType'],
                'empty' => ['fixedItemType'],
            ];
            if (($concept['period_type'] ?? null) !== $context
                || ! in_array($conceptType, $allowedTypes[$factType] ?? [], true)) {
                $invalid[] = $field;

                continue;
            }
            if (! in_array($context, ['instant', 'duration'], true)
                || ! in_array($unit, ['GBP', 'pure'], true)
                || ! in_array($factType, ['numeric', 'text', 'date', 'boolean', 'empty'], true)
                || ($factType !== 'numeric' && $unit !== 'pure')) {
                $invalid[] = $field;

                continue;
            }
            if (is_string($dimensions)) {
                $dimensions = json_decode($dimensions, true) ?: [];
            }
            if (is_array($dimensions) && isset($dimensions['dimension'], $dimensions['member'])) {
                $dimensions = [$dimensions];
            }
            if ($requiresDimension && (! is_array($dimensions) || $dimensions === [])) {
                $invalid[] = $field;

                continue;
            }
            foreach (is_array($dimensions) ? $dimensions : [] as $dimension) {
                $dimensionQName = $dimension['dimension'] ?? '';
                $memberQName = $dimension['member'] ?? '';
                $dynamicAccountsStatus = $field === 'metadata_accounts_status' && ! filled($memberQName);
                if (! preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*:([A-Za-z_][A-Za-z0-9_.-]*)$/', $dimensionQName, $dimensionMatch)
                    || (! $dynamicAccountsStatus && ! preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*:([A-Za-z_][A-Za-z0-9_.-]*)$/', $memberQName, $memberMatch))) {
                    $invalid[] = $field;
                    break;
                }
                $dimensionNamespace = $dimension['namespace'] ?? $namespace;
                $dimensionConcept = $concepts[$dimensionNamespace.'|'.$dimensionMatch[1]] ?? null;
                $memberConcept = $dynamicAccountsStatus ? true : ($concepts[$dimensionNamespace.'|'.$memberMatch[1]] ?? null);
                $allowedAccountsStatusMembersExist = $dynamicAccountsStatus
                    && isset($concepts[$dimensionNamespace.'|AuditExempt-NoAccountantsReport'], $concepts[$dimensionNamespace.'|AuditExemptWithAccountantsReport']);
                if (! $dimensionConcept || ! $memberConcept
                    || ($dynamicAccountsStatus && ($dimensionQName !== 'bus:AccountsStatusDimension' || ! $allowedAccountsStatusMembersExist))
                    || ! str_ends_with((string) ($dimensionConcept['substitution_group'] ?? ''), 'dimensionItem')
                    || ($requiresDimension && ! in_array($dimension['context_element'] ?? null, ['segment', 'scenario'], true))) {
                    $invalid[] = $field;
                    break;
                }
            }
        }

        $invalid = array_values(array_unique($invalid));

        return [
            'valid' => $invalid === [] && $errors === [],
            'checked' => count($mappings),
            'concepts_indexed' => count($concepts),
            'invalid_fields' => $invalid,
            'errors' => array_slice($errors, 0, 20),
        ];
    }

    private function indexSchema(string $path, array &$concepts, array &$errors): void
    {
        $document = new DOMDocument;
        $document->preserveWhiteSpace = false;
        if (! @$document->load($path, LIBXML_NONET)) {
            $errors[] = 'Could not parse taxonomy schema: '.basename($path);

            return;
        }
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('xs', 'http://www.w3.org/2001/XMLSchema');
        $namespace = $document->documentElement?->getAttribute('targetNamespace');
        if (! $namespace) {
            return;
        }
        foreach ($xpath->query('/xs:schema/xs:element[@name]') ?: [] as $element) {
            $concepts[$namespace.'|'.$element->getAttribute('name')] = [
                'type' => $element->getAttribute('type'),
                'period_type' => $element->getAttributeNS('http://www.xbrl.org/2003/instance', 'periodType'),
                'substitution_group' => $element->getAttribute('substitutionGroup'),
            ];
        }
    }
}
