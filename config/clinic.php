<?php

return [
    // Working name. Change it here (or CLINIC_NAME in .env) when the final name is chosen.
    'name' => env('CLINIC_NAME', 'عيادة الديمو'),

    // Everything is stored in UTC and shown in this timezone.
    'timezone' => 'Africa/Cairo',

    // Demo data: same seed + same DEMO_TODAY => same data and same demo-facts.json.
    'demo_seed' => (int) env('DEMO_SEED', 2027),
    'demo_today' => env('DEMO_TODAY') ?: null, // Y-m-d, Cairo date. Empty = today.
    'demo_time' => env('DEMO_TIME') ?: null,   // HH:MM, Cairo. Pins the clock for filming (needs DEMO_TODAY). Empty = real clock.

    // One shared password for every demo user (written in the README).
    'demo_password' => env('DEMO_PASSWORD', 'demo1234'),
];
