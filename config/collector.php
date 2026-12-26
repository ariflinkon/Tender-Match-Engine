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
    // Checks of the newest pages, in Bangladesh time: every hour, unless .env names the times. A check ends at the first page it knows.
    'light_times' => array_values(array_filter(array_map('trim', explode(',', (string) env('COLLECTOR_LIGHT_TIMES', implode(',', array_map(fn (int $hour): string => sprintf('%02d:00', $hour), range(0, 23)))))))),
    'light_pages' => 15,
    'max_list_pages' => 400,
    // The one-time reading of older pages goes back this far, and leaves this many of the day's requests to the other runs.
    'backfill_days' => 60,
    'backfill_leaves' => 1000,
    'allowed_hosts' => ['www.eprocure.gov.bd'],
    'forbidden_paths' => ['/LotPckDocs.jsp', '/LoginSrBean'],
];
