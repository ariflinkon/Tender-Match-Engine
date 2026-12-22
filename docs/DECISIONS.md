# Decisions

| Date | Decision | Why |
|---|---|---|
| 2026-12-22 | Raw portal pages are not committed. Fixtures stay in a private folder on the server | The repository is public, BPPA claims copyright, and notices name officials (rules 14 and 15) |
| 2026-12-22 | The contact address in the User-Agent is `support@geckox.net` | It is the public address on geckox.net. Rule 3 needs an email |
| 2026-12-22 | Phase 0 requests are at least 5 seconds apart, more than rule 4's minimum of 3 | The build prompt asks for 5 in this check |
| 2026-12-22 | The first CAPTCHA stop was left in place and put to the owner | Rule 5 says only a human resumes the collector, even when the stop looks like a false alarm |
| 2026-12-22 | The detector ignores CAPTCHA text inside the sidebar login form and its script | That code is on every public page. A CAPTCHA anywhere else still stops the run |
| 2026-12-22 | Use PHP 8.4 by full path in cron | `/usr/bin/php` is 8.3 and follows the hosting panel setting |
| 2026-12-22 | Guidance ranges are stored per document type, never shared | e-PW2A differs from e-PW3 on capacity, liquid assets and joint ventures |
| 2026-12-22 | For e-PW2A turnover, use F from 0.4 to 1.5 and return `NEEDS_DOC` inside that range | The document gives two conflicting ranges, so the wide one avoids a false answer |
| 2026-12-22 | Each source has its own stop. The BPPA list stays stopped | Approved by the owner after the BPPA page loaded a reCAPTCHA script |
| 2026-12-22 | A 401 on `robots.txt` alone means "no valid file" and does not trip the collector. A 401 on any data page does | Rule 7 says to obey a valid file if one appears, and the owner knew it returned 401 |
| 2026-12-22 | The owner told us to complete every phase without waiting between them, push to GitHub and deploy on geckox.net | Message from the owner. The section 4 hard rules still apply |
| 2026-12-22 | The live app is at `geckox.net/tender`, not on a subdomain. `APP_BASE_PATH` holds the path. Existing sites on the account are not touched | The owner asked for a path on the main domain |
| 2026-12-22 | Money uses `brick/math` decimals | Exact arithmetic that does not need the `bcmath` extension |
| 2026-12-22 | Our cookies carry the path `/tender`, and our session cookie has its own name | The main site shares the domain and sets its own `XSRF-TOKEN`. Both sites share one origin, so a script fault in one can reach the other; a subdomain would separate them |
| 2026-12-22 | The built files, OCR data and PDF reader files are committed | The server has no Node process, and it installs from Git. The build uses relative addresses, so one build works under any path |
| 2026-12-22 | Our own small component set. The starter kit's Wayfinder, Radix, toast and passkey parts are removed | Fewer files to load on slow phones, and admin sign-in needs a password plus a code |
| 2026-12-22 | Lists export as CSV and reports as a print page, where the browser saves a PDF | CSV opens in Excel. Bangla text in server-made PDFs breaks easily, and the browser draws it right |
| 2026-12-22 | Browser alerts carry no text. The page fetches it after a sign-in check | Nothing about a company passes through the push services |
| 2026-12-22 | Until EPS documents arrive, an admin records payments by hand. The fake gateway refuses to run in production | No contract with EPS may be invented |
| 2026-12-22 | The collector starts paused, and each start needs a written reason from an admin | Rule 5, and the owner should choose the first live run |
| 2026-12-22 | The live database began with the 50 notices saved in Phase 0, read from disk | Real public notices, with no new request to e-GP |
| 2026-12-22 | While no mail account is set, the verify page says so and gives the support address. An admin can verify a user | Saying that a link was sent would be false |
| 2026-12-22 | Daytime checks of e-GP run three times (09:00, 15:00, 21:00), not hourly as in section 6.2. The times are in config | The owner wants fewer visits, so that e-GP does not block us |
| 2026-12-22 | The night pass reads back to the start of the last whole pass, not to the first page it knows | A daytime check reads 5 pages. Stopping at those would have missed every new tender below them |
