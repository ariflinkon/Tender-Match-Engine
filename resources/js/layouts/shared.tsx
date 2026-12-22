import { router, usePage } from '@inertiajs/react';
import { Moon, Sun } from 'lucide-react';
import { useState } from 'react';
import { Notice } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

export function Brand({ small }: { small?: boolean }) {
    return (
        <span className="inline-flex items-center gap-2.5 font-display leading-tight font-bold">
            <svg viewBox="0 0 32 32" className="size-8 shrink-0" aria-hidden>
                <path d="M16 1.5 28.6 8.75v14.5L16 30.5 3.4 23.25V8.75Z" fill="#178A5C" />
                <path d="M16 1.5 28.6 8.75 16 16Z" fill="#0F766E" />
                <path d="M16 16 28.6 8.75v14.5Z" fill="#149074" />
                <path d="M8.5 13h15M8.5 19h9" stroke="#fff" strokeWidth="2.6" />
                <path d="M21 16v6" stroke="#fff" strokeWidth="2.6" />
            </svg>
            <span className={small ? 'text-base' : 'text-lg'}>Tender Match Engine</span>
        </span>
    );
}

export function LanguageButton() {
    const { locale } = useText();

    return (
        <button
            type="button"
            lang={locale === 'bn' ? 'en' : 'bn'}
            onClick={() => router.post(to('/language'), { locale: locale === 'bn' ? 'en' : 'bn' }, { preserveScroll: true })}
            className="min-h-11 rounded px-3 font-medium hover:bg-current/10"
        >
            {locale === 'bn' ? 'English' : 'বাংলা'}
        </button>
    );
}

export function ThemeButton() {
    const { t } = useText();
    const [dark, setDark] = useState(() => document.documentElement.classList.contains('dark'));
    const Icon = dark ? Sun : Moon;

    function change() {
        document.documentElement.classList.toggle('dark', !dark);
        document.cookie = `appearance=${dark ? 'light' : 'dark'};path=${to('') || '/'};max-age=31536000;samesite=lax`;
        setDark(!dark);
    }

    return (
        <button
            type="button"
            onClick={change}
            aria-label={t(dark ? 'theme.light' : 'theme.dark')}
            className="inline-flex size-11 items-center justify-center rounded hover:bg-current/10"
        >
            <Icon className="size-5" aria-hidden />
        </button>
    );
}

export function Flash() {
    const { flash } = usePage<Shared>().props;

    return (
        <>
            {flash.error && (
                <Notice tone="stop" className="mb-5">
                    {flash.error}
                </Notice>
            )}
            {flash.success && (
                <Notice tone="good" className="mb-5">
                    {flash.success}
                </Notice>
            )}
        </>
    );
}
