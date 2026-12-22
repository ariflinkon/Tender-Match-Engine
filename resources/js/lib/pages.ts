export interface PageText {
    page: number;
    text: string;
}

export const MAX_PAGES = 60;
export const MAX_CHARS = 20_000;

/** A page with almost no text is a picture, so it needs OCR. */
export const isScan = (text: string): boolean => text.replace(/\s/g, '').length < 40;

/** The Tender Data Sheet names many instruction clauses close together. These pages are offered first. */
export function dataSheetPages(pages: PageText[]): number[] {
    return pages
        .filter(({ text }) => (text.match(/ITT\s*(?:Sub-?\s*)?(?:Clause\s*)?\d+\s*\.\s*\d+/gi) ?? []).length >= 2)
        .map(({ page }) => page)
        .slice(0, MAX_PAGES);
}

/** Reads "3-7, 12" in either set of digits. */
export function readRange(text: string, last: number): number[] {
    const found = new Set<number>();
    for (const [, from, to] of text
        .replace(/[০-৯]/g, (digit) => String(digit.charCodeAt(0) - 0x09e6))
        .matchAll(/(\d+)(?:\s*[-–]\s*(\d+))?/g)) {
        for (let page = Number(from); page <= Math.min(Number(to ?? from), last); page++) {
            if (page >= 1) {
                found.add(page);
            }
        }
    }

    return [...found].sort((a, b) => a - b).slice(0, MAX_PAGES);
}

/** 3, 4, 5, 9 becomes "3-5, 9". */
export function writeRange(pages: number[]): string {
    const runs: [number, number][] = [];
    for (const page of pages) {
        const run = runs.at(-1);
        if (run && run[1] === page - 1) {
            run[1] = page;
        } else {
            runs.push([page, page]);
        }
    }

    return runs.map(([from, to]) => (from === to ? String(from) : `${from}-${to}`)).join(', ');
}
