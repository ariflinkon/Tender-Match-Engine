/** Money is a decimal string everywhere. Whole taka and paisa are kept as a BigInt, never as a float. */

const UNITS: Record<string, bigint> = {
    কোটি: 10_000_000n,
    crores: 10_000_000n,
    crore: 10_000_000n,
    cr: 10_000_000n,
    লক্ষ: 100_000n,
    লাখ: 100_000n,
    lakhs: 100_000n,
    lakh: 100_000n,
    lacs: 100_000n,
    lac: 100_000n,
    হাজার: 1_000n,
    thousand: 1_000n,
};

export const englishDigits = (text: string): string => text.replace(/[০-৯]/g, (digit) => String(digit.charCodeAt(0) - 0x09e6));
export const banglaDigits = (text: string): string => text.replace(/[0-9]/g, (digit) => String.fromCharCode(0x09e6 + Number(digit)));

const paisa = (number: string): bigint => {
    const [whole, part = ''] = number.split('.');

    return BigInt(whole) * 10_000n + BigInt(part.slice(0, 4).padEnd(4, '0'));
};

/** Reads what people type: "2.5 কোটি", "২৫০ লাখ", "25000000". The server has the final say; this gives the echo beside the box. */
export function parseMoney(input: string): string | null {
    const text = englishDigits(input)
        .toLowerCase()
        .replace(/৳|\btk\.?|\bbdt\b|টাকা|মাত্র|\/-|,/g, ' ')
        .replace(/(\d) (?=\d)/g, '$1')
        .trim();
    if (/^\d+(\.\d+)?$/.test(text)) {
        return text;
    }
    const units = Object.keys(UNITS).join('|');
    if (!new RegExp(`^(\\d+(\\.\\d+)?\\s*(${units})\\s*)+(\\d+(\\.\\d+)?)?$`).test(text)) {
        return null;
    }
    let total = 0n;
    for (const [, number, unit] of text.matchAll(new RegExp(`(\\d+(?:\\.\\d+)?)\\s*(${units})?`, 'g'))) {
        total += paisa(number) * (unit ? UNITS[unit] : 1n);
    }

    return String(total / 10_000n);
}

/** Whole taka from a decimal string, rounded. */
export function taka(amount: string): bigint {
    const negative = amount.startsWith('-');
    const value = (paisa(amount.replace('-', '')) + 5_000n) / 10_000n;

    return negative ? -value : value;
}

/** 13333333 becomes 1,33,33,333. */
export function group(amount: string | bigint): string {
    const text = String(typeof amount === 'bigint' ? amount : taka(amount));
    const sign = text.startsWith('-') ? '-' : '';
    const digits = text.replace('-', '');

    return digits.length <= 3 ? sign + digits : `${sign}${digits.slice(0, -3).replace(/\B(?=(\d{2})+$)/g, ',')},${digits.slice(-3)}`;
}

/** A stored amount as people write it, for an input box: 20000000.00 becomes 2,00,00,000. */
export const forInput = (amount: unknown): string => {
    const text = String(amount ?? '');

    return /^\d+(\.0+)?$/.test(text) ? group(text) : text;
};

export function compact(amount: string | bigint, locale: 'bn' | 'en'): string {
    const value = typeof amount === 'bigint' ? amount : taka(amount);
    const size = value < 0n ? -value : value;
    const [divisor, unit] =
        size >= 10_000_000n
            ? [10_000_000n, locale === 'bn' ? 'কোটি' : 'crore']
            : size >= 100_000n
              ? [100_000n, locale === 'bn' ? 'লাখ' : 'lakh']
              : [1n, ''];
    if (divisor === 1n) {
        return group(value);
    }
    const hundredths = String((size * 100n + divisor / 2n) / divisor).padStart(3, '0');
    const fraction = hundredths.slice(-2).replace(/0+$/, '');

    return `${value < 0n ? '-' : ''}${hundredths.slice(0, -2)}${fraction ? `.${fraction}` : ''} ${unit}`;
}

/** Assessed capacity: (A × N × 1.25) − B, with N in years and at least 1. */
export function capacity(bestYear: bigint, months: number, commitments: { remaining: bigint; months_left: number }[]): bigint {
    const window = Math.max(12, months);
    const busy = commitments.reduce(
        (sum, item) => sum + (item.months_left <= window ? item.remaining : (item.remaining * BigInt(window)) / BigInt(item.months_left)),
        0n,
    );

    return (bestYear * BigInt(window) * 125n) / 1200n - busy;
}
