<?php

return [
    // Google reCAPTCHA v2 / v3 secret for verifying submissions from the
    // public website's demo-booking form. Leave blank to skip verification.
    'recaptcha' => [
        'secret'  => env('RECAPTCHA_SECRET'),
        'min_score' => (float) env('RECAPTCHA_MIN_SCORE', 0.5),
    ],

    // Bearer/header token required for admin endpoints on this API app
    // (GET /api/leads). Optional — endpoint returns 503 if unset.
    'api_admin_token' => env('API_ADMIN_TOKEN'),

    // Public URL of the ramcat admin — used to build absolute modal image URLs
    // (image files live in ramcat/public/storage/).
    'ramcat_public_url' => env('RAMCAT_PUBLIC_URL', 'https://admin.catcomputerpoint.com'),
];
