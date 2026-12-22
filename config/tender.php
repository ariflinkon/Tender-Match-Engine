<?php

return [
    // The app lives under this path of the domain, such as "tender" for geckox.net/tender. Empty means the root.
    // Page routes in the built assets carry it too, so a change needs a new build.
    'base_path' => trim((string) env('APP_BASE_PATH', ''), '/'),

    'trial_days' => 14,
    'grace_days' => 3,
    // Fewer days than this before closing leaves no time to fix a gap.
    'fix_days' => 5,
    // Matches under this score are not stored.
    'min_score' => 40,
    'strong_score' => 70,

    'mail_per_minute' => (int) env('MAIL_PER_MINUTE', 10),
    'mail_per_day' => (int) env('MAIL_PER_DAY', 100),

    'support_email' => env('SUPPORT_EMAIL', 'support@geckox.net'),

    'telegram' => [
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'username' => env('TELEGRAM_BOT_USERNAME'),
        'secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],
    'push' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        // The only hosts a browser subscription may point at.
        'hosts' => ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com', 'notify.windows.com'],
    ],

    // "none" until EPS documents arrive. "fake" works outside production only.
    'payment_gateway' => env('PAYMENT_GATEWAY', 'none'),
    // What the fake gateway answers in browser tests, such as paid.
    'fake_payment' => env('PAYMENT_FAKE_RESULT'),
    'eps' => ['hash_key' => env('EPS_IPN_KEY')],
    'license_provider' => env('LICENSE_PROVIDER', 'none'),

    'admin_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_ALLOWED_IPS', ''))))),

    'backup' => ['key' => env('BACKUP_KEY'), 'disk' => env('BACKUP_DISK', 'local'), 'keep_days' => 14],
];
