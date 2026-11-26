<?php

return [
    // Who gets alert emails. Empty: every owner account's email.
    'emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('ALERT_EMAILS', ''))))),

    // A problem must last this long before an email goes out, so a quick automatic restart stays quiet.
    'grace_seconds' => (int) env('ALERT_GRACE_SECONDS', 120),

    // Daily summary email, server time (UTC). 13:00 UTC is 8:00 in New York (winter time).
    'daily_summary_at' => env('ALERT_DAILY_SUMMARY_AT', '13:00'),
];
