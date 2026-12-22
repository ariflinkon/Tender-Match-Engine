import { describe, expect, it } from 'vitest';
import { dataSheetPages, isScan, readRange, writeRange } from './pages';

describe('document pages', () => {
    it('offers pages that name several clauses', () => {
        const pages = [
            { page: 1, text: 'Invitation for Tender' },
            { page: 2, text: 'ITT 13.1(a) five years. ITT 14.1(b) Tk 2 crore' },
            { page: 3, text: 'see ITT 5.1' },
        ];
        expect(dataSheetPages(pages)).toEqual([2]);
    });

    it('spots scanned pages', () => {
        expect(isScan('  12 \n ')).toBe(true);
        expect(isScan('The Tenderer shall have a minimum of five years of general experience')).toBe(false);
    });

    it('reads and writes ranges', () => {
        expect(readRange('৩-৫, 9', 20)).toEqual([3, 4, 5, 9]);
        expect(readRange('18-40', 20)).toEqual([18, 19, 20]);
        expect(readRange('0, x', 20)).toEqual([]);
        expect(readRange('1-500', 500)).toHaveLength(60);
        expect(writeRange([3, 4, 5, 9])).toBe('3-5, 9');
    });
});
