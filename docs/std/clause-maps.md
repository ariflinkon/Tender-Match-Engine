# Clause maps: e-PW2A and e-PW3A

Read on 22 December 2026 from BPPA's published PDFs:

- e-PW2A: https://bppa.gov.bd/upload/standarddocument/2025-11-10-16-39-02-e-PW2A.pdf (published 6 Nov 2025)
- e-PW3A: https://bppa.gov.bd/upload/standarddocument/2025-10-26-15-55-41-e-PW3A.pdf (published 25 Oct 2025)

**How far to trust this.** The text was read through a web page reader that cut each PDF off in the contract award part of the TDS, so later sections were not read. Figures below came back as quotes or close paraphrase. Check them against the PDF itself before they become a template in Phase 5.

## e-PW2A: open tendering, up to BDT 5 crore

| Clause | Requirement | Pattern or guidance in the TDS |
|---|---|---|
| ITT 5.13 | Licences | list, or "none" |
| ITT 13.1(a) | General construction experience | number of years; about 3 suggested |
| ITT 13.1(b) | Similar completed contracts | number, period, minimum value in Tk; 50% to 80% of the estimate suggested |
| ITT 14.1(a) | Average annual construction turnover, public sector | Tk amount; see the conflict below |
| ITT 14.1(b) | Liquid assets, working capital or credit line | Tk amount; (T ÷ N) × E, T usually 2 to 3 months |
| ITT 14.1(c) | Minimum tender capacity | **60% to 75%** of the official estimate |
| ITT 15.1 | Key personnel | table: position, total years, similar years |
| ITT 16.1 | Equipment | table: type, minimum number, source |
| ITT 17.1 | Joint venture allowed or not | not allowed when the estimate is **below BDT 3 crore** |
| ITT 17.2 | JV minimum shares | total 100%, lead 40%, each other partner 25%, for 14.1(b) and 14.1(c) |
| ITT 17.5 | JV business share | lead highest, each other partner at least 25% |
| ITT 18.1 | Subcontracting | up to 30% of the Works by value |
| ITT 23.1(j) | Extra documents | list |
| ITT 29.1(h) | Audit reports | number of past years; 1 or 2 suggested |
| ITT 30.1 | Tender validity | days; normally 60 to 150 |
| ITT 32.1 | Tender security | Tk amount; no more than 3% of the estimate |

Capacity uses the same formula as e-PW3: (A × N × 1.25) − B, with N taken as 1 when under 12 months.

**Conflicts inside the document**

1. Turnover, ITT 14.1(a): the text says the multiplier runs from 0.4 to 0.75, and the example uses 0.5 (Tk 4 crore over 12 months gives Tk 2 crore). The formula beside it says F is 1 to 1.5.
2. The JV share table has no row for turnover, ITT 14.1(a). In e-PW3 the matching clause has one. The simulator must not assume 40% and 25% for turnover here.

## e-PW3A: one stage, two envelopes, any value

| Clause | Requirement | Pattern or guidance in the TDS |
|---|---|---|
| ITT 13.1(a) | General construction experience | number of years; 3 given as a common example |
| ITT 13.1(b) | Similar completed contracts, public sector | number, period, minimum value in Tk; 50% to 80% of the estimate suggested |
| ITT 14.1(b) | Average annual construction turnover, public sector | Tk amount; (E ÷ N) × F, F from 1 to 1.5, N at least 1 year |
| ITT 14.1(c) | Liquid assets, working capital or credit line | Tk amount; (T ÷ N) × E, T usually 3 to 4 months |
| ITT 14.1(d) | Minimum tender capacity | 70% to 80% of the official estimate |
| ITT 15.1 | Key personnel | table: position, total years, similar years |
| ITT 16.1 | Equipment | table: type, minimum number, source |
| ITT 17.2 | JV minimum shares | total 100%, lead 40%, each other partner 25%, for 14.1(b) to (d) |
| ITT 17.5 | JV business share | lead highest, each other partner at least 25% |
| ITT 18.1 | Subcontracting | up to 30% of the Works |
| ITT 23.2(m), 23.3(d) | Extra documents, technical and financial offer | list. The instructions text gave 23.3(c), so check this one |
| ITT 32.1 | Tender validity | days; normally 60 to 150 |
| ITT 34.1 | Tender security | Tk amount; no more than 3% of the estimate |

The financial offer is opened only after the technical report is approved (ITT 51.1).

## Changes this makes to the build prompt

- **Section 8.2:** the 70% to 80% capacity range is wrong for e-PW2A, which uses 60% to 75%. T is 2 to 3 months, not 3 to 4.
- **Section 8.6:** the JV simulator must also be blocked for e-PW2A tenders with an estimate below BDT 3 crore, unless the tender's own document allows a JV.
- **Section 8.2, liquid assets:** e-PW3A prints T ÷ N, which supports the build prompt's choice of T ÷ N over the N ÷ T printed in e-PW3.
- Clause letters shift between documents: 14.1(b) is turnover in e-PW3 and e-PW3A, but liquid assets in e-PW2A. A parser must detect the document type before reading any clause.

## e-PW2B: limited tendering

| Clause | Requirement |
|---|---|
| ITT 5.1 | Enlistment with the procuring entity |
| ITT 12.1 | Liquid assets, T usually 2 to 3 months |
| ITT 13.1 | Key personnel |
| ITT 14.1 | Equipment |
| ITT 15 | Joint ventures are not permitted |
| ITT 26.1 | Tender validity |
| ITT 28.1 | Tender security |

It has no tender capacity clause. The same caution applies: compare with the published PDF before trusting a template.
