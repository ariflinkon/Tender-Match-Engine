import { defineConfig } from '@playwright/test';

// Another port, with its own database, lets the phone and the desktop run side by side.
const port = Number(process.env.E2E_PORT ?? 8123);
// The app runs under /tender here, as it does on the live server.
const env = {
    APP_ENV: 'local',
    APP_URL: `http://127.0.0.1:${port}`,
    APP_BASE_PATH: 'tender',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: `${import.meta.dirname}/storage/e2e-${port}.sqlite`,
    SESSION_PATH: '/tender',
    QUEUE_CONNECTION: 'sync',
    CACHE_STORE: 'file',
    MAIL_MAILER: 'array',
    GECKOX_URL: `http://127.0.0.1:${port + 1}`,
    GECKOX_TOOL_SECRET: 'e2e-secret',
    PHP_CLI_SERVER_WORKERS: '4',
};
Object.assign(process.env, env);

export default defineConfig({
    testDir: 'e2e',
    outputDir: `storage/e2e-results/${port}`,
    workers: 1,
    timeout: 60_000,
    use: { baseURL: `http://127.0.0.1:${port}/tender/`, locale: 'bn-BD', timezoneId: 'Asia/Dhaka', actionTimeout: 8_000 },
    projects: [
        { name: 'phone', use: { viewport: { width: 360, height: 780 }, hasTouch: true } },
        { name: 'desktop', use: { viewport: { width: 1280, height: 900 } } },
    ],
    webServer: [
        { reuseExistingServer: !process.env.CI, command: `node e2e/site.mjs ${port}`, url: `http://127.0.0.1:${port + 1}/` },
        {
            // PHP's server directly: "artisan serve" leaves its workers running, and then the test run never ends.
            reuseExistingServer: !process.env.CI,
            command: `touch storage/e2e-${port}.sqlite && php artisan migrate:fresh --seed --force && php artisan db:seed --class=DemoSeeder && cd public && exec php -q -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
            url: `http://127.0.0.1:${port}/tender/up`,
            timeout: 60_000,
            env,
        },
    ],
});
