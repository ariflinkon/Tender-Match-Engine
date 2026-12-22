# What the owner still has to supply

| Input | Without it | Where it goes |
|---|---|---|
| Permission letter to BPPA, sent and answered | Launch gate. Keep the collector paused or decide knowingly | Outside the app |
| A hosting account or VPS of its own | A break-in on another site of the account could reach this app's files | Before real customers enter financial data |
| Repository made private | Anyone can read the product's code | GitHub, Settings, General |
| Mail account (`support@geckox.net` or another) | No daily brief or reminder emails from this app. Alerts still appear in the app | `.env`: `MAIL_USERNAME`, `MAIL_PASSWORD`, then `MAIL_MAILER=smtp` |
| Telegram bot from BotFather | Telegram alerts stay off | `.env`: `TELEGRAM_BOT_TOKEN`, `TELEGRAM_BOT_USERNAME` |
| Backup storage outside this hosting account | Backups are encrypted but sit on the same server | `.env`: `BACKUP_DISK` and its settings |
| A copy of `BACKUP_KEY` kept somewhere safe | A backup cannot be opened | Copy it from `.env` |
| At least 10 real Works tender documents (e-PW2A, e-PW2B, e-PW3) | Reading is tested only on made-up sheets that follow the published wording | Test privately. Never commit them |
| Lawyer's review of the legal pages on geckox.net for this product | Customers rely on general terms | Main admin of geckox.net |

After any change to `.env`, run `php artisan config:cache`. Put passwords and keys straight into the server's `.env`. Never send them in chat or commit them.

No longer missing: the licence contract is `docs/store-api.md` in the License Panel repository, and EPS is handled by geckox.net's own checkout.
