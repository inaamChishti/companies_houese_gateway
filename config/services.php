<?php

return [
    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],
    'postmark' => ['token' => env('POSTMARK_TOKEN')],
    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'arelle' => [
        'binary' => env('ARELLE_BINARY'),
        'timeout' => (int) env('ARELLE_TIMEOUT', 180),
    ],
    'companies_house' => [
        'taxonomy_schema' => env('COMPANIES_HOUSE_TAXONOMY_SCHEMA') ?: 'https://xbrl.frc.org.uk/FRS-102/2026-01-01/FRS-102-2026-01-01.xsd',
        'taxonomy_root' => env('COMPANIES_HOUSE_TAXONOMY_ROOT') ?: base_path('companies houses/FRC-2026-Taxonomy-v1.0.0/FRC-2026-Taxonomy-v1.0.0'),
        'taxonomy_version' => env('COMPANIES_HOUSE_TAXONOMY_VERSION', 'FRC-2026-v1.0.0'),
        'simulation_enabled' => env('COMPANIES_HOUSE_SIMULATION_ENABLED', false),
        'xml' => [
            'mode' => env('CH_XML_MODE', 'test'),
            'test_url' => env('CH_XML_TEST_URL', 'https://xmlgw.companieshouse.gov.uk/v1-0/xmlgw/Gateway'),
            'test_presenter_id' => env('CH_XML_TEST_PRESENTER_ID'),
            'test_auth_value' => env('CH_XML_TEST_AUTH_VALUE'),
            'test_email' => env('CH_XML_TEST_EMAIL'),
            'test_package_reference' => env('CH_XML_TEST_PACKAGE_REFERENCE', '0012'),
            'test_contact_name' => env('CH_XML_TEST_CONTACT_NAME'),
            'test_contact_number' => env('CH_XML_TEST_CONTACT_NUMBER'),
            'test_flag' => env('CH_XML_TEST_FLAG', '1'),
            'allow_test_submission' => env('CH_XML_TEST_SUBMISSION_ENABLED', false),
            'form_submission_schema' => env('CH_XML_FORM_SUBMISSION_SCHEMA') ?: resource_path('schemas/companies-house/FormSubmission-v2-11.xsd'),
            'envelope_schema' => env('CH_XML_ENVELOPE_SCHEMA') ?: resource_path('schemas/companies-house/Egov_ch-v2-0.xsd'),
            'live_enabled' => env('CH_XML_LIVE_ENABLED', false),
        ],
    ],
];
