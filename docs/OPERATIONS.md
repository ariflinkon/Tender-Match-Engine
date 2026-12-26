# Running the live app

Address: https://geckox.net/tender

| Part | Place on the server |
|---|---|
| App | `~/domains/geckox.net/tender-app` |
| Public files | `~/domains/geckox.net/public_html/tender`, written by `deploy/install.sh` |
| Settings and secrets | `tender-app/.env` |
| Errors | `tender-app/storage/logs` |
| Database | `u612047205_tender` |

In every command below, `php` means `/opt/alt/php84/usr/bin/php`, run inside the app folder.

## Open the data admin

Administrators of geckox.net can open this area, and nobody else.

Daily work (collector, data quality, rules, reports, companies, notices) is also in the main admin: Products, Tender Match Engine. The steps below open the protected area, which also has customers' own data and the security log.

1. Sign in to the main admin at `geckox.net/panel` and open Products, Tender Match Engine, Settings, "Open the protected area".
2. The first time, scan the QR code with an authenticator app and enter the code.

`php artisan admin:list` shows who has access. Someone who lost the phone: `php artisan admin:reset-code <id>`.

## How it hangs together with geckox.net

Accounts, packages, coupons, orders, payments and invoices are on geckox.net, and the License Panel keeps the term of each licence. This app asks geckox.net what a customer may use: when they sign in, every 15 minutes while they work, and for everyone at 06:05 and 08:50. The contract is `docs/online-tools.md` in the Business Hub repository.

`GECKOX_TOOL_SECRET` in this `.env` must equal `TENDER_TOOL_SECRET` in the `.env` of geckox.net. To change it, set both and run `php artisan config:cache` in both apps. If they differ, nobody can sign in and the free preview is empty.

## Start collecting tenders

Admin, Collector, write a reason, press Start. From the server: `php artisan collector:start --reason="who decided and why"`, which refuses if the portal had blocked us. It then runs by itself: new tenders every hour, and a longer pass at 00:30. Once, it also reads the older pages of the list for tenders that are still open (run `backfill`, a few days, only while no other run works, and it goes on where it was after a stop). For fewer checks, set `COLLECTOR_LIGHT_TIMES=09:00,15:00,21:00` in `.env` and run `php artisan config:cache`.

It stops itself on a 401, 403, 429, CAPTCHA or login redirect on a data page, and stays stopped. Read the reason and look at the portal in your own browser before you start it again. Never work around a block.

`robots.txt` on e-GP answers 401. The app treats that as "there is no valid file" and goes on. If you read rule 5 as covering this file too, leave the collector paused.

When collecting is stopped for long, save notice pages from your own browser and add them in Admin, Data quality.

## Put a new version live

On your computer: `npm run build`, run the tests, commit and push. On the server:

```
git pull --ff-only
sh deploy/install.sh
sh deploy/check.sh
```

The server reads the repository without a password while it is public. After you make it private, add a read-only deploy key: run `ssh-keygen -t ed25519 -f ~/.ssh/tender_deploy` on the server, add the `.pub` file in GitHub under Settings, Deploy keys, and point the remote at `git@github.com:ariflinkon/Tender-Match-Engine.git`.

To go back: `git checkout <older commit>`, then the same two scripts. Migrations do not run backwards by themselves.

## Cron

Two entries, every minute: `artisan schedule:run`, and `artisan queue:work --stop-when-empty --max-time=50 --tries=3` under `flock`.

## Backups

One encrypted file each night at 02:30 in `storage/app/private/backups`, kept for 14 days. To restore: `php artisan backup:restore backups/<file>`. It replaces every row, so try it on a copy first, and once a month.

## Daily look

`php artisan app:status`, or Admin, Overview.

| Sign | Do |
|---|---|
| Collector `open` | Read the reason in Admin. A person decides |
| Failed jobs above 0 | `php artisan queue:failed`, fix, then `php artisan queue:retry all` |
| Unread pages above 5% | The portal changed its layout. Correct the parser and raise its `VERSION` |
| `geckox.net … secret MISSING` | Set the shared secret, see above |
| A customer paid but still sees the old plan | Admin, Customers, the company, "Check the package again" |
