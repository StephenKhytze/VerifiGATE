<?php

return [
    'ocr' => [
        'url' => env('OCR_URL'),
        'token' => env('OCR_TOKEN'),
        'timeout' => (float) env('OCR_TIMEOUT', 15),
    ],

    'station_token' => env('STATION_TOKEN'),

    // unavailable = every student scan goes to the guard
    // stub_compliant = fake "compliant" result, for demos only
    'uniform_mode' => env('UNIFORM_MODE', 'unavailable'),

    'duplicate_window_seconds' => 30,

    // Exemption types that allow any clothes (normalized names, see Names::norm)
    'any_clothes_exemptions' => ['CIVILIAN'],

    // PLACEHOLDERS: calibrate with real scan data
    'thresholds' => [
        'ocr_high' => 90.0,          // weakest of number/name line confidence, 0-100
        'name_min' => 85.0,          // name similarity vs the matched record, 0-100
        'name_only_min' => 92.0,     // name-only matching
        'name_only_margin' => 8.0,   // best match must beat the runner-up by this much
        'guardian_min' => 92.0,      // visitor name vs guardian name
        'visitor_min_lines' => 4,    // "readable ID of some kind"
        'visitor_min_mean' => 0.6,
    ],

    // Printed text that every school ID carries. A student or employee ID without it is not accepted.
    'school' => [
        // Phrases separated by | in .env, for example SCHOOL_ID_TEXT="LAGUNA COLLEGE|SAMPLE SCHOOL"
        'id_text' => array_values(array_filter(array_map(
            'trim',
            explode('|', (string) env('SCHOOL_ID_TEXT', 'LAGUNA COLLEGE'))
        ))),

        // PLACEHOLDERS: calibrate with real scans
        'id_text_min_similarity' => 90.0,   // 0-100, best matching piece of text vs the phrase
        'id_text_min_confidence' => 0.6,    // 0-1, OCR confidence of the line(s) that matched
    ],

    'pickup' => [
        // Only students in these section levels can be collected by an authorized visitor
        'eligible_levels' => ['elem', 'junior_high'],

        // Active authorizations allowed per student, including the assigned guardian
        'max_authorizations' => 3,
    ],

    'visitors' => [
        // The name read from an unregistered visitor's ID is kept only in this cache, never in the database
        'name_cache_store' => env('VISITOR_NAME_CACHE_STORE', 'file'),
        'name_ttl_minutes' => 10,
    ],

    'notifications' => [
        // mock | semaphore | off   (off = no notification rows are created or sent)
        'driver' => env('NOTIFY_DRIVER', 'mock'),

        // Mock outcome: delivered | sent | fail
        'mock_result' => env('NOTIFY_MOCK_RESULT', 'delivered'),

        // app.timezone is UTC, so message times and the Important panel use this zone
        'timezone' => 'Asia/Manila',

        // Seconds to wait before retry 1 and retry 2 (so 3 attempts in total)
        'backoff' => [10, 60],

        // Important panel: age before a stuck message becomes an alert, and the card cap
        'unsent_after_minutes' => 2,
        'unconfirmed_after_minutes' => 5,
        'important_limit' => 20,
    ],

    'reports' => [
        // School days are Manila days; queries convert to app.timezone
        'timezone' => 'Asia/Manila',

        // ISO weekdays that are school days per level (1 = Monday ... 7 = Sunday)
        'school_days' => [
            'junior_high' => [1, 2, 3, 4, 5],
            'senior_high' => [1, 2, 3, 4, 5],
            'college' => [1, 2, 3, 4, 5, 6],
        ],

        // Demo data only: JHS and SHS arrivals after this Manila time are stamped late
        'demo_late_after' => '07:15',

        // Flag reasons that count as incidents (chart and Uniform Violations card)
        'incident_flags' => ['uniform_non_compliant'],

        // Stand-in until the class module defines which students each faculty member teaches.
        // Roles, names and titles now come from the signed-in account.
        'mock' => [
            'faculty' => ['program' => 'BSIT', 'year' => 1],
        ],
    ],

    'accounts' => [
        // Shipped role defaults (permission keys; '*' = every permission).
        // Role-level edits live in the role_permissions table and win over this baseline.
        'role_defaults' => [
            'admin' => ['*'],
            'faculty' => [
                'student_records.view',
                'student_records.export',
                'events.view',
                'attendance.mark',
                'classes.view',
                'reports.faculty_dashboard',
                'reports.export',
            ],
            'guard' => [
                'gate.guard_screen',
                'gate.manual_entry',
                'gate.turnstile',
                'visitors.view',
                'visitors.authorize_pickup',
                'events.view',
                'events.entry',
                'notifications.view',
            ],
        ],
    ],

    'crop_url' => env('CROP_URL', 'http://127.0.0.1:8003'),
];
