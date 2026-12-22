import { defineConfig } from '@playwright/test';

// The app runs under /tender here, as it does on the live server.
const env = {
    APP_ENV: 'local',
    APP_URL: 'http://127.0.0.1:8123',
    APP_BASE_PATH: 'tender',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: `${import.meta.dirname}/storage/e2e.sqlite`,
    SESSION_PATH: '/tender',
    QUEUE_CONNECTION: 'sync',
    CACHE_STORE: 'file',
    MAIL_MAILER: 'array',
    PAYMENT_GATEWAY: 'fake',
    PAYMENT_FAKE_RESULT: 'paid',
    PHP_CLI_SERVER_WORKERS: '4',
};
Object.assign(process.env, env);

export default defineConfig({
    testDir: 'e2e',
    outputDir: 'storage/e2e-results',
    workers: 1,
    timeout: 60_000,
    use: { baseURL: 'http://127.0.0.1:8123/tender/', locale: 'bn-BD', timezoneId: 'Asia/Dhaka', actionTimeout: 8_000 },
    projects: [
        { name: 'phone', use: { viewport: { width: 360, height: 780 }, hasTouch: true } },
        { name: 'desktop', use: { viewport: { width: 1280, height: 900 } } },
    ],
    webServer: {
        // PHP's server directly: "artisan serve" leaves its workers running, and then the test run never ends.
        reuseExistingServer: !process.env.CI,
        command: 'touch storage/e2e.sqlite && php artisan migrate:fresh --seed --force && php artisan db:seed --class=DemoSeeder && cd public && exec php -q -S 127.0.0.1:8123 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
        url: 'http://127.0.0.1:8123/tender/up',
        timeout: 60_000,
        env,
    },
});
