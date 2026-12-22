# Phases 1 to 10

22 December 2026. The owner asked for every phase in one go, so this is one report. Phase 0 has its own: [PHASE0_REPORT.md](PHASE0_REPORT.md).

## Joining geckox.net, 22 December 2026

Built: one account and one checkout with geckox.net, a product page and free preview there, a panel for customers in the GeckoX style, a start with three answers, eligibility figures read from the notice, a list of papers and steps on every tender, a private calendar, and a data admin opened from the main admin. The sign-up, payment, coupon and legal pages here are gone.

```
php artisan test                Tests: 130 passed (679 assertions)
npm test                        Tests: 14 passed (14)
npx playwright test             all pass on phone and desktop. OCR runs on desktop only
```

Both sites were also run together by hand: sign in, start, packages, sign out of both, and the admin area refusing a customer. Not done: a real EPS purchase, and the reading of figures on many live notices. The numbers below are from before this change.

## Test results

```
php artisan test                Tests: 155 passed (692 assertions)
npm test                        Tests: 14 passed (14)
npm run types:check             no errors
npx playwright test             contractor flow, OCR, language and theme: 5 passed, 1 skipped (OCR runs on desktop only)
                                readable in light and dark, admin panel: 3 passed on phone, 3 passed on desktop
sh tools/compare-notices.sh     50 agree, 0 differ.   (on the server, with real saved notices)
sh deploy/check.sh              All as expected.      (live site)
```

The browser tests run at 360 px and 1280 px. The readability tests use axe with the WCAG A and AA rules, contrast included.

Matching, measured on a development machine with SQLite: 1,000 open tenders for one company takes 0.8 s the first time and 0.34 s when nothing changed. For 500 companies that is about 7 minutes; the target is 15. It has not been measured on the server under load.

## What each phase has, and what is still open

"Open" means the phase's own "done when" is not met yet.

| Phase | Built | Open |
|---|---|---|
| 1 Foundation | Sign-up, companies, team, roles, company isolation, two languages, themes, components with a local preview page, CI, install script | Email verification has not been tried with a real mailbox. No mail account yet |
| 2 Tender data | e-GP collector with every stop rule, parsers, versions, estimate resolver, health page, manual import | Three nights unattended, and the 80% estimate target, both need the collector running. The BPPA source is not built, because BPPA is stopped |
| 3 Profile | All sections, money reader, completeness, document dates, reminders, encrypted figures | The owner's own 10-minute test on a phone |
| 4 Matching | Work types, relevance, first-stage verdicts with sources, search, saved filters, capacity | The owner's review of 30 matches. The 200 hand-labelled titles do not exist: only 13 open Works notices were on hand |
| 5 Documents | Reading and OCR in the browser, templates, confirmation, second-stage verdicts, JV simulator, print report | Accuracy on 10 real tender documents. Tested on made-up sheets only |
| 6 Alerts | Daily brief, in-app, email, push, Telegram, quiet hours, pipeline, checklists | Real email and Telegram delivery need their accounts |
| 7 Billing | Plans, trial, limits, coupons, invoices, refunds record, renewals, licence sync behind an interface | EPS sandbox purchase and the licence server need their documents. Online payment is off |
| 8 Admin | All areas in section 12, two-step code required, audit log | The owner's own walk-through |
| 9 Public site | Landing, plans, help, legal drafts, sample result, social image | Lawyer's review. Largest Contentful Paint is not measured on a real phone; first load is about 165 KB compressed |
| 10 Hardening | Content policy, isolation tests, encrypted backups with a restore test, operations guide, checklist | Load test on the server, an outside security review, and the launch gates |

## Different from the build prompt

- Export is CSV and the report is a print page that the browser saves as PDF.
- The live address is a path on geckox.net, as the owner asked. The app and the main site therefore share one web origin.
- Web requests run on PHP 8.3, the setting of the domain. Cron uses 8.4.

## For the owner to raise early

The hosting account runs other sites under the same user, WordPress among them. A break-in on one could expose this app's files. The build prompt says to move the app to its own account before real customers store financial data here.
