import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { Brand } from '@/components/brand';
import { Flash, LanguageButton, ThemeButton } from '@/layouts/shared';
import { type Key, useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

const areas: [string, Key][] = [
    ['', 'admin.overview'],
    ['/collector', 'admin.collector'],
    ['/quality', 'admin.quality'],
    ['/rules', 'admin.rules'],
    ['/matches', 'admin.matches'],
    ['/customers', 'admin.customers'],
    ['/content', 'admin.content'],
    ['/security', 'admin.security'],
];

/** The data screens of this tool. Orders, packages and licences are in the main admin, one click back. */
export default function AdminLayout({ children }: PropsWithChildren) {
    const { props, url } = usePage<Shared>();
    const { t } = useText();
    const path = url.split('?')[0];

    return (
        <div className="min-h-dvh">
            <header className="deep">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <span className="flex flex-wrap items-center gap-4">
                        <Brand ground="dark" />
                        <a
                            href={`${props.site}/panel`}
                            className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/20 px-3 font-medium hover:bg-white/10"
                        >
                            <ArrowLeft className="size-4" aria-hidden />
                            {t('admin.back')}
                        </a>
                    </span>
                    <span className="flex items-center gap-1">
                        <span className="mr-2 text-sm">{props.admin?.name}</span>
                        <LanguageButton />
                        <ThemeButton />
                        <button
                            type="button"
                            className="min-h-11 rounded-lg px-3 font-medium hover:bg-white/10"
                            onClick={() => router.post(to('/admin/logout'))}
                        >
                            {t('nav.logout')}
                        </button>
                    </span>
                </div>
                <nav className="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-3 pb-3 sm:px-5" aria-label={t('nav.main')}>
                    {areas.map(([area, label]) => (
                        <Link
                            key={area}
                            href={to(`/admin${area}`)}
                            aria-current={(area === '' ? path === to('/admin') : path.startsWith(to(`/admin${area}`))) ? 'page' : undefined}
                            className="inline-flex min-h-11 items-center rounded-xl px-3 font-medium whitespace-nowrap hover:bg-white/10 aria-[current=page]:bg-lime aria-[current=page]:text-rail"
                        >
                            {t(label)}
                        </Link>
                    ))}
                </nav>
            </header>
            <main id="content" className="mx-auto max-w-7xl px-4 py-7 sm:px-6">
                <Flash />
                {children}
            </main>
        </div>
    );
}
