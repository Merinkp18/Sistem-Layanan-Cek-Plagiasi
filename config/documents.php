<?php

return [
    'malware_scanner' => [
        'binary' => env('CLAMAV_SCAN_BINARY'),
        'timeout' => (int) env('CLAMAV_SCAN_TIMEOUT', 120),
    ],
];
