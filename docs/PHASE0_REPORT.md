# Phase 0 report: feasibility

**Status on 22 December 2026: in progress. No verdict yet.** The access check stopped after its first request and is waiting for the owner to resume it.

## What is known so far

**The tender list page opens from the Hostinger server.** One request with an honest User-Agent:

| Time (UTC) | Page | Status | Time taken | Size |
|---|---|---|---|---|
| 02:25:59 | `/resources/common/StdTenderSearch.jsp?h=t` | 200 | 0.33 s | 51,518 bytes |

**Why it stopped.** The script stops on any CAPTCHA marker, and the page contains the word. All five matches are in the script of the sidebar login form. No CAPTCHA box or challenge was in the page. It looks like a false alarm, but hard rule 5 leaves resuming to a person.

**How the list loads its rows.** The page arrives with no tender rows. Its script then sends a POST to `/TenderDetailsServlet` with `funName=AllTenders`, `keyword`, `pageNo`, `size`, `homeWSearch`, `approve=false` and `h=t`, and puts the returned table rows in the page. The page's code sends no login or token in that request. The POST itself has **not been tried from the server**, so this is not yet proof that tender data can be read.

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

All of these need the access check to be resumed:

- List rows, three notices, APP search and the BPPA Works list from the server
- `robots.txt`. It returned 401 in the owner's earlier check, which would trigger a stop, so it runs last
- Tracing one live tender to its plan package and estimate
- Fixtures: 50 notices, 5 list pages, 3 APP result pages

## For the owner to check

- Decide whether the access check may resume
- Make the GitHub repository private
- Send the permission letter to BPPA
- Check which mailbox plan the account has
