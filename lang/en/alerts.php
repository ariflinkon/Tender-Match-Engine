<?php

return [
    'brief' => [
        'title' => 'Today\'s list: :count new matches',
        'body' => ":list\n\nClosing within 3 days: :closing · Amended: :amended · Documents expiring: :expiring",
        'none' => 'No new tender matches your work today.',
    ],
    'match' => [
        'title' => 'Good match: :title',
        'body' => 'Closes :closes. Open it for the details.',
    ],
    'closing' => [
        'title' => 'Closing soon: :title',
        'body' => 'Closes :closes. It is safer to pay the security a day early.',
    ],
    'amendment' => [
        'title' => 'Amended: :title',
        'body' => 'Changed: :fields. See the old and new values in the app.',
    ],
    'document_expiry' => [
        'title' => ':name expires in :days days',
        'body' => 'It expires on :date. Renew early so no tender is held up.',
    ],
    'billing' => [
        'title' => 'Your plan ends in :days days',
        'body' => 'It ends on :date. If you renew early, the remaining days are kept.',
    ],
];
