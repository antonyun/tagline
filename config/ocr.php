<?php

return [
    // remote = HTTP microservice (ocr-service/), local = tesseract binary on this machine
    'driver' => env('OCR_DRIVER', 'remote'),

    // Engines the service can run, and the one used by default (upload checkbox, "Extract text" button).
    // Must be enabled on the service (OCR_ENGINES there). With driver=local only "tesseract" is used.
    'engines' => ['paddle', 'tesseract'],
    'engine' => env('OCR_ENGINE', 'paddle'),

    'languages' => env('OCR_LANGUAGES', 'eng+rus+kor'),   // Tesseract only; Paddle ignores it
    'psm' => env('OCR_PSM', '6'),
    'timeout' => (int) env('OCR_TIMEOUT', 120),

    'remote' => [
        'url' => env('OCR_SERVICE_URL'),          // e.g. https://ocr.example.com
        'token' => env('OCR_SERVICE_TOKEN'),      // optional; leave empty if the service has no auth
        'verify_tls' => (bool) env('OCR_VERIFY_TLS', true),
    ],

    'local' => [
        'binary' => env('TESSERACT_BIN', 'tesseract'),
    ],
];