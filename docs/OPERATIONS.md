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

## Become the first admin

1. Sign up at `/tender/register`.
2. On the server: `php artisan admin:grant your@email super_admin`. This also verifies the email.
3. Sign in, open Settings, Account, and turn on the two-step code.
4. Open `/tender/admin` and sign in with the password and the code.

## Start collecting tenders

Admin, Collector, write a reason, press Start. It then runs by itself: new tenders at 09:00, 15:00 and 21:00 Bangladesh time, and a full pass at 00:30. To change the daytime checks, set `COLLECTOR_LIGHT_TIMES=09:00,15:00,21:00` in `.env` and run `php artisan config:cache`.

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
| A user cannot verify the email | Admin, Customers, the company, Verify |
