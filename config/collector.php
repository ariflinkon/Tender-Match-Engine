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
    'light_pages' => 5,
    'max_list_pages' => 150,
    'allowed_hosts' => ['www.eprocure.gov.bd'],
    'forbidden_paths' => ['/LotPckDocs.jsp', '/LoginSrBean'],
];
