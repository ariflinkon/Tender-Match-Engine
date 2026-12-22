# Phase 0 report: feasibility

**Verdict on 22 December 2026: GO.** The primary source works from the Hostinger server without a login: list, notices and the official estimate. It was tested in one morning session only, so night runs and long-term stability are unproven.

**Before customers use it:** BPPA's written permission is still a launch gate (section 19). GO means the data can be read, not that its commercial use is approved.

## Access from the Hostinger server

The check used 10 of its 20 requests. Another 58 collected fixtures. All 68 are in the server log: 67 returned 200, with a median of 0.17 s and a maximum of 0.72 s, and `robots.txt` returned 401. Each was at least 5 seconds after the last, with an honest User-Agent and no login or cookies.

| Time (UTC) | Page | Status | Seconds | Bytes | Content |
|---|---|---|---|---|---|
| 02:25:59 | Tender list page | 200 | 0.33 | 51,518 | Page frame, no rows |
| 02:30:25 | List rows, POST `/TenderDetailsServlet` | 200 | 0.68 | 11,346 | 10 live tenders, 65,188 pages in total |
| 02:30:31 | Notice 1320555 | 200 | 0.22 | 28,271 | Loaded, not read field by field |
| 02:30:37 | Notice 1389969 | 200 | 0.17 | 27,593 | Full notice, see below |
| 02:30:43 | Notice 1397314 | 200 | 0.19 | 25,328 | Loaded, not read field by field |
| 02:30:49 | APP search page | 200 | 0.31 | 841,516 | Search form |
| 02:30:56 | BPPA Works list | 200 | 0.71 | 53,230 | 10 notices, and a CAPTCHA script |
| 02:34:44 | APP search, one package | 200 | 0.24 | 743 | The exact package and its estimate |
| 02:34:51 | APP search, whole plan | 200 | 0.15 | 6,780 | First 10 packages of the plan |
| 02:41:16 | `robots.txt` | 401 | 0.12 | 39 | `{"code":"401","message":"Unauthorized"}` |

**Three stops**

1. *e-GP list page.* The word is only in the script of the sidebar login form. The owner approved resuming on 22 December. The detector now ignores that form and its script.
2. *BPPA Works list.* The page loads Google's reCAPTCHA script (`recaptcha/api.js`) but shows no CAPTCHA box, and its table of notices was readable. The owner approved going on with e-GP only. BPPA stays stopped.
3. *`robots.txt`, HTTP 401.* This was the last planned request, and e-GP is stopped again. No valid robots file exists to obey.

## How the pages load their data

| Data | Request | Notes |
|---|---|---|
| Tender list rows | POST `/TenderDetailsServlet` with `funName=AllTenders`, `keyword`, `pageNo`, `size`, `homeWSearch`, `approve=false`, `h=t` | Tried. Returns table rows without a login, cookie or token. The page count is in a hidden `totalPages` field |
| Tender notice | GET `/resources/common/ViewTender.jsp?id={ID}&h=t` | Tried |
| APP results | POST `/SearchServlet` with `action=Search`, `financialYear`, `appId`, `pkgNo`, `pageNo`, `size` and other filters | Tried. Returns APP ID, office, district, package, estimate in taka and method. An empty result has the marker `noRecordFound` |

## Tracing one live tender

Tender 1389969, a road and drain contract in Dhaka South City Corporation, closing 6 January 2027 at 14:00.

| Field in the notice | Value |
|---|---|
| APP ID | 229516 |
| Package number | `Z4_WD-16-SP-Ward-35_2026-27` |
| Method | OTM |
| Tender security | Tk 400,000 |
| Lower bound from security at 3% | Tk 1,33,33,333 |
| Official estimate, APP search on the same package number | **Tk 1,76,08,066** (`17608066.00, OTM`) |
| Security as a share of the estimate | 2.27%, so the figure is in taka and within the 3% guidance |

The notice names no turnover, experience or liquid asset figure, which agrees with the build prompt. It does name the official in charge, with an address and phone number, so the parser must drop those fields (rule 15).

## Server facts

| Item | Result |
|---|---|
| Location | Mumbai node, CloudLinux |
| PHP CLI | `/usr/bin/php` is 8.3.38. `/opt/alt/php84/usr/bin/php` is 8.4.29. 8.5.14 is also installed |
| PHP extensions | All that were checked are present in 8.3 and 8.4 CLI, except `sodium` |
| CLI memory limit | 2048 MB on 8.3, 512 MB on 8.4 |
| Disabled functions, 8.3 | `exec`, `shell_exec`, `system`, `passthru`, `popen`, `symlink`, `link` and others |
| Disabled functions, 8.4 CLI | None in the default setting. Do not rely on this |
| `proc_open` | Available in both |
| Database | MariaDB 12.3.4 |
| Cron | Works every minute. Six entries already run on the account, five of them every minute |
| SMTP | `smtp.hostinger.com` answers on ports 465 and 587 |
| Mail limits | Hostinger publishes 100 a day per mailbox on trial or legacy free plans, 1,000 on Business Starter, 3,000 on Standard and Premium. The plan of this account's mailbox was not checked |
| Database limits | Hostinger publishes 3 GB per database and 75 connections per user for the plan that replaced Business |

A free mailbox at 100 emails a day would not carry a daily brief to more than about 100 users.

## Tender document rules

e-PW2A and e-PW3A are read and mapped in `docs/std/clause-maps.md`. Three results change the build prompt:

1. e-PW2A asks for tender capacity of 60% to 75% of the estimate, not 70% to 80%.
2. e-PW2A does not allow a joint venture when the estimate is below BDT 3 crore.
3. e-PW2A contradicts itself on the turnover multiplier: 0.4 to 0.75 in the text, 1 to 1.5 in the formula.

## Test results

`php tools/phase0/captcha-test.php`:

```
PASS  login sidebar only
PASS  plain page
PASS  challenge without sidebar
PASS  challenge beside sidebar
PASS  challenge before sidebar
PASS  challenge script before login script
PASS  verification code prompt
```

## Fixtures

50 notices (13 Works, 34 Goods, 2 Physical Services, 1 whose nature was not matched), 5 list pages and 3 APP result pages. One of the APP pages is an empty result. They are in `~/tme-phase0/out` on the server, outside every web root. They are not in this repository because it is public.

All 50 notices carry an APP ID and the same field labels. Consultant notices use different labels for some fields.

## Not done, and why

- Night-time and multi-day behaviour: needs the collector to run for days.
- Estimate match rate across many tenders: one was traced. Phase 2 measures the rest.
- The BPPA backup list stays stopped, so the only working backup is manual import.
- The plan of the account's mailbox was not checked.
- 10 real tender documents from the owner have not arrived.

## For the owner to check

- Send the permission letter to BPPA
- Make the GitHub repository private
- Check which mailbox plan the account has
