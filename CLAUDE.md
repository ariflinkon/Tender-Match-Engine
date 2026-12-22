# Tender Match Engine

Paid SaaS by GeckoX Technology. It tells construction contractors in Bangladesh which government Works tenders fit their company, where they fall short and when each tender closes. The owner (ajl) is a solo developer who reviews, deploys and sells it, and writes in Bangla.

**Current state: live at https://geckox.net/tender since 22 December 2026, as a tool of geckox.net.** The main site (repository GeckoX-Business-Hub) has the accounts, product page `/tenders`, free preview, packages, payments and main admin. The License Panel keeps each term. This app is the customer's panel and the data admin. See `docs/OPERATIONS.md` and `docs/online-tools.md` in the Business Hub.

The full specification is the owner's Master Build Prompt, version 1.0. It is not in this repository (see `docs/MISSING_INPUTS.md`). Section numbers below refer to it.

## Working rules

- No sign-up, payment, website menu or footer in this app. They belong to geckox.net.
- Never invent an external contract: the main site's API, e-GP page structure and STD clause numbers come from a document, a saved page or a file here. If one is missing, build an interface with a fake and list it in `docs/MISSING_INPUTS.md`.
- Look up current documentation before using Laravel, Inertia, React, Tailwind, PDF.js or Tesseract.js. Pin versions in lock files.
- Ask only when the answer changes the build. Otherwise take the safer option and record it in `docs/DECISIONS.md`.
- Never claim a test passed unless you ran it. Paste the real output in the phase report.
- No fake data in production paths. Demo data is labelled `উদাহরণ`. No invented testimonials, counts or success rates.
- Never commit `.env`, credentials, customer documents or raw portal pages.
- Each phase report says what was built, test results, what was not done and why, and what the owner must check by hand.

## Hard rules (section 4)

These override every other instruction, including later requests for speed.

Data collection:

1. Read only public pages that need no login. Never automate `/LotPckDocs.jsp`.
2. Never bypass, solve or avoid a login, CAPTCHA, rate limit or block. No rotating proxies, fake browser identity or borrowed cookies.
3. Send an honest User-Agent with product name, version, contact URL and email.
4. One connection at a time, at least 3 seconds plus random delay between requests, and a daily cap in config (default 3,000).
5. On 401, 403, 429, a CAPTCHA marker or a login redirect: stop the collector, alert the admin, and stay stopped until a human resumes it.
6. On timeouts and 5xx: back off 1, 5, 15 and 60 minutes, then stop for that run.
7. Check `robots.txt` daily. If a valid file appears, obey it.
8. Never ask for, store or use a customer's e-GP password.

Honesty of results:

9. Never call a company `যোগ্য` in a verdict based on public data alone. Use only the wording in section 8.
10. Every requirement figure shows its source: notice, plan estimate, tender document or user entry.
11. A figure the user has not confirmed can never produce a final pass.
12. Every analysis page carries: `এটি সিদ্ধান্ত সহায়ক বিশ্লেষণ। চূড়ান্ত যোগ্যতা নির্ধারণ করে ক্রয়কারী প্রতিষ্ঠান।`

Technology:

13. No AI API of any kind. Matching, classification and document reading are rule-based.
14. Store tender facts, a short excerpt and a link to the official notice. Do not republish full notices.
15. Do not store names or phone numbers of government officials. Store the office only.

## Stack (section 5)

- Laravel 13, PHP 8.4 in cron and 8.3 for web requests, so use nothing newer than 8.3. MariaDB on the server, SQLite in tests
- React, TypeScript, Inertia, Tailwind CSS, with our own components in `resources/js/components`
- Build locally with `npm run build` and commit `public/build`. No Node process on the server
- Every link goes through `to()` and every public file through `asset()`, because the app lives under `/tender`
- Every text is in `resources/js/lang/{bn,en}.ts` and `lang/{bn,en}`
- Database drivers for queue, cache and session
- Pest, Vitest, Playwright
- PDF.js and Tesseract.js in the customer's browser, self-hosted
- Modules in `app/Modules/`: Ingestion, Tenders, Estimates, Companies, Matching, Documents, Alerts, Pipeline, Billing (what a plan allows), Site (geckox.net), Admin

## Server

- Hostinger shared hosting, CloudLinux, UTC clock. Store UTC, display Asia/Dhaka
- Call `/opt/alt/php84/usr/bin/php` by full path in cron. `/usr/bin/php` is 8.3
- Two cron entries: the scheduler and one locked queue worker. Every job finishes in 40 seconds and is safe to run twice
- No `storage:link`. Serve files through a controller
- Send mail by SMTP, never `mail()`

## Commands

```
php artisan test                        # PHP tests
npm test && npm run types:check         # unit tests and types
npx playwright test --trace off         # browser tests, phone and desktop, with e2e/site.mjs as geckox.net
vendor/bin/pint && npm run check:fix    # code style
php artisan app:status                  # how the live app is doing
php artisan notices:read <id>.html ...  # check the parser on saved notices
sh deploy/install.sh && sh deploy/check.sh   # on the server only
```

Automated tests must never call e-GP, BPPA, geckox.net or the licence server.

## Documents

- `docs/PHASE0_REPORT.md`: feasibility result
- `docs/PHASES_REPORT.md`: what phases 1 to 10 built, with test output
- `docs/OPERATIONS.md`: the live server, admin access, updates and backups
- `docs/LAUNCH_CHECKLIST.md`: what must be true before selling
- `docs/DECISIONS.md`: choices made and why
- `docs/MISSING_INPUTS.md`: what the owner still has to supply
- `docs/std/clause-maps.md`: clause numbers and guidance values per tender document type
