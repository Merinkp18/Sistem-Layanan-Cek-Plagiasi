<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'siakad' => [
        'base_url' => env('PORTAL_BASE_URL'),
        'timeout' => (int) env('PORTAL_TIMEOUT', 30),
        'profile_fields' => [
            'name' => env('PORTAL_PROFILE_NAME_FIELD'),
            'identity' => env('PORTAL_PROFILE_IDENTITY_FIELD'),
            'department' => env('PORTAL_PROFILE_DEPARTMENT_FIELD'),
            'role' => env('PORTAL_PROFILE_ROLE_FIELD'),
        ],
        'profile_roles' => [
            'mahasiswa' => env('PORTAL_PROFILE_STUDENT_VALUE'),
            'dosen' => env('PORTAL_PROFILE_LECTURER_VALUE'),
        ],
        'profile_role_markers' => [
            'mahasiswa' => env('PORTAL_PROFILE_STUDENT_MARKER_FIELD'),
            'dosen' => env('PORTAL_PROFILE_LECTURER_MARKER_FIELD'),
        ],
    ],

    'applicant_profile' => [
        'social_accounts' => [
            'instagram_library' => env('PROFILE_INSTAGRAM_LIBRARY_URL', 'https://www.instagram.com/perpustakaansyekhnurjaticirebon/'),
            'instagram_cinta_pustaka' => env('PROFILE_INSTAGRAM_CINTA_PUSTAKA_URL', 'https://www.instagram.com/cintapustaka.snj_/'),
            'tiktok_cinta_pustaka' => env('PROFILE_TIKTOK_CINTA_PUSTAKA_URL', 'https://www.tiktok.com/@cintapustaka.snj_'),
        ],
    ],

];
