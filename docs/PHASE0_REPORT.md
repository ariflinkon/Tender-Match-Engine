# Phase 0 report: feasibility

**Status on 22 December 2026: in progress. No final verdict yet.** The results so far point to GO: the list, its rows, three notices and the APP search page all open from the Hostinger server. Tracing a tender to its estimate is still open. The access check has stopped a second time and waits for the owner.

## Access from the Hostinger server

Seven of the 20 allowed requests are used. Each was at least 5 seconds after the last, with an honest User-Agent and no login or cookies.

| Time (UTC) | Page | Status | Seconds | Bytes | Content |
|---|---|---|---|---|---|
| 02:25:59 | Tender list page | 200 | 0.33 | 51,518 | Page frame, no rows |
| 02:30:25 | List rows, POST `/TenderDetailsServlet` | 200 | 0.68 | 11,346 | 10 live tenders, 65,188 pages in total |
| 02:30:31 | Notice 1320555 | 200 | 0.22 | 28,271 | Loaded, not read field by field |
| 02:30:37 | Notice 1389969 | 200 | 0.17 | 27,593 | Full notice, see below |
| 02:30:43 | Notice 1397314 | 200 | 0.19 | 25,328 | Loaded, not read field by field |
| 02:30:49 | APP search page | 200 | 0.31 | 841,516 | Search form |
| 02:30:56 | BPPA Works list | 200 | 0.71 | 53,230 | 10 notices, and a CAPTCHA script |

This is one short morning session. It does not show how the portal behaves at night or over days.

**Two stops, both on a CAPTCHA marker**

1. *e-GP list page.* The word is only in the script of the sidebar login form. The owner approved resuming on 22 December. The detector now ignores that form and its script.
2. *BPPA Works list.* The page loads Google's reCAPTCHA script (`recaptcha/api.js`) but shows no CAPTCHA box, and its table of notices was readable. The check is stopped and stays stopped until the owner decides.

## How the pages load their data

| Data | Request | Notes |
|---|---|---|
| Tender list rows | POST `/TenderDetailsServlet` with `funName=AllTenders`, `keyword`, `pageNo`, `size`, `homeWSearch`, `approve=false`, `h=t` | Tried. Returns table rows without a login, cookie or token. The page count is in a hidden `totalPages` field |
| Tender notice | GET `/resources/common/ViewTender.jsp?id={ID}&h=t` | Tried |
| APP results | POST `/SearchServlet` with `action=Search`, `financialYear`, `appId`, `pkgNo`, `pageNo`, `size` and other filters | Read from the page's script. **Not tried yet** |

## Tracing one live tender

Tender 1389969, a road and drain contract in Dhaka South City Corporation, closing 6 January 2027 at 14:00.

| Field in the notice | Value |
|---|---|
| APP ID | 229516 |
| Package number | `Z4_WD-16-SP-Ward-35_2026-27` |
| Method | OTM |
| Tender security | Tk 400,000 |
| Lower bound from security at 3% | Tk 1,33,33,333 |
| Official estimate | Not looked up yet |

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

## Not done, and why

The check is stopped, so these are open:

- The official estimate of tender 1389969 from the APP search
- `robots.txt`. It returned 401 in the owner's earlier check, which would trigger another stop, so it runs last
- Fixtures: 50 notices, 5 list pages, 3 APP result pages

The SMTP plan of the account's mailbox and the server's behaviour over several nights were not checked.

## For the owner to check

- Decide whether the access check may resume after the second stop
- Make the GitHub repository private
- Send the permission letter to BPPA
- Check which mailbox plan the account has
