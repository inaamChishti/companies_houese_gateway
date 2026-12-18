<?php

return [
    // New accounts must be provisioned by an authorised administrator until an invitation workflow exists.
    'public_registration' => env('ALLOW_PUBLIC_REGISTRATION', false),
];
