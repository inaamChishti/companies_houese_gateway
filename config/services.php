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
    'arelle' => ['binary' => env('ARELLE_BINARY')],
    'companies_house' => [
        'taxonomy_schema' => env('COMPANIES_HOUSE_TAXONOMY_SCHEMA') ?: 'https://xbrl.frc.org.uk/FRS-102/2026-01-01/FRS-102-2026-01-01.xsd',
        'simulation_enabled' => env('COMPANIES_HOUSE_SIMULATION_ENABLED', false),
        'xml' => [
            'mode' => env('CH_XML_MODE', 'test'),
            'test_url' => env('CH_XML_TEST_URL'),
            'test_presenter_id' => env('CH_XML_TEST_PRESENTER_ID'),
            'test_auth_value' => env('CH_XML_TEST_AUTH_VALUE'),
            'test_email' => env('CH_XML_TEST_EMAIL'),
            'test_package_reference' => env('CH_XML_TEST_PACKAGE_REFERENCE', '0012'),
            'test_contact_name' => env('CH_XML_TEST_CONTACT_NAME'),
            'test_contact_number' => env('CH_XML_TEST_CONTACT_NUMBER'),
            'test_flag' => env('CH_XML_TEST_FLAG', '1'),
            'form_submission_schema' => env('CH_XML_FORM_SUBMISSION_SCHEMA') ?: resource_path('schemas/companies-house/FormSubmission-v2-11.xsd'),
            'live_enabled' => env('CH_XML_LIVE_ENABLED', false),
        ],
    ],
];
