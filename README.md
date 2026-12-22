# Tender Match Engine

Shows construction contractors in Bangladesh which government Works tenders fit their company, where they fall short and when each tender closes. By GeckoX Technology. Live at https://geckox.net/tender

## Work on it

Needs PHP 8.3 or 8.4, Composer and Node 22.

```
composer install && npm ci
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan db:seed --class=DemoSeeder   # made-up tenders, refused in production
npm run build && php artisan serve
```

## Test it

```
php artisan test
npm test && npm run types:check
npx playwright test --trace off
```

Read [CLAUDE.md](CLAUDE.md) for the rules, [docs/OPERATIONS.md](docs/OPERATIONS.md) for the live server and [docs/MISSING_INPUTS.md](docs/MISSING_INPUTS.md) for what is still needed.
