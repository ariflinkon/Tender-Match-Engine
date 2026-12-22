<?php

/*
 * Collector limits. The hard rules set the floor: never below 3 seconds between requests,
 * never more than one connection, and never a login page.
 */
return [
    'user_agent' => env('COLLECTOR_USER_AGENT', 'TenderMatchEngine/1.0 (+https://geckox.net/tender; support@geckox.net)'),
    'delay_seconds' => max(3, (int) env('COLLECTOR_DELAY', 3)),
    'jitter_ms' => 1000,
    'daily_cap' => (int) env('COLLECTOR_DAILY_CAP', 3000),
    'timeout' => 25,
    'job_seconds' => 35,
    'backoff_minutes' => [1, 5, 15, 60],
    'raw_page_days' => 30,
    // Daytime checks of the newest pages, in Bangladesh time. The owner wants few of them, so that e-GP is not visited too often.
    'light_times' => array_values(array_filter(array_map('trim', explode(',', (string) env('COLLECTOR_LIGHT_TIMES', '09:00,15:00,21:00'))))),
    'light_pages' => 5,
    'max_list_pages' => 150,
    'allowed_hosts' => ['www.eprocure.gov.bd'],
    'forbidden_paths' => ['/LotPckDocs.jsp', '/LoginSrBean'],
];
