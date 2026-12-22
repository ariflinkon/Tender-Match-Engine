import { usePage } from '@inertiajs/react';
import bn from '@/lang/bn';
import en from '@/lang/en';
import { banglaDigits, compact, englishDigits, group } from '@/lib/money';
import type { Named, Shared } from '@/types';

export type Key = keyof typeof bn;

/** Text, numbers and dates in the reader's language and digits. */
export function useText() {
    const { locale, digits } = usePage<Shared>().props;
    const messages: Record<Key, string> = locale === 'en' ? en : bn;
    const num = (value: string | number): string => (digits === 'bn' ? banglaDigits(String(value)) : englishDigits(String(value)));
    const t = (key: Key, params: Record<string, string | number> = {}): string =>
        num(messages[key].replace(/\{(\w+)\}/g, (whole, name: string) => String(params[name] ?? whole)));
    const show = (iso: string, options: Intl.DateTimeFormatOptions): string =>
        num(
            new Intl.DateTimeFormat(locale === 'en' ? 'en-GB' : 'bn-BD-u-ca-gregory', { timeZone: 'Asia/Dhaka', ...options }).format(
                new Date(iso),
            ),
        );

    return {
        t,
        num,
        locale,
        /** For keys built from data. Falls back to the raw word, so nothing is ever blank. */
        label: (group: string, value: string | null | undefined): string =>
            (value ? (messages[`${group}.${value}` as Key] ?? value) : '') as string,
        named: (item: Named): string => (locale === 'en' ? item.name_en : item.name_bn),
        money: (amount: string | bigint): string => `৳${num(group(amount))}`,
        short: (amount: string | bigint): string => `৳${num(compact(amount, locale))}`,
        date: (iso: string): string => show(iso, { day: 'numeric', month: 'short', year: 'numeric' }),
        time: (iso: string): string => show(iso, { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }),
        /** "3 days left", in whole hours on the last day. */
        left: (iso: string): string => {
            const hours = Math.floor((new Date(iso).getTime() - Date.now()) / 3_600_000);

            return hours < 0
                ? t('time.closed')
                : hours < 1
                  ? t('time.under_hour')
                  : hours < 48
                    ? t('time.hours', { n: hours })
                    : t('time.days', { n: Math.floor(hours / 24) });
        },
        ago: (iso: string): string => {
            const minutes = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 60_000));

            return minutes < 60
                ? t('time.minutes_ago', { n: minutes })
                : minutes < 2880
                  ? t('time.hours_ago', { n: Math.floor(minutes / 60) })
                  : t('time.days_ago', { n: Math.floor(minutes / 1440) });
        },
    };
}
