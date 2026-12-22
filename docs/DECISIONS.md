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
