import { Link, router, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { Brand, Flash, ThemeButton } from '@/layouts/shared';
import { type Key, useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

const areas: [string, Key, string[]][] = [
    ['', 'admin.overview', []],
    ['/collector', 'admin.collector', ['data_editor']],
    ['/quality', 'admin.quality', ['data_editor']],
    ['/rules', 'admin.rules', ['data_editor']],
    ['/matches', 'admin.matches', ['support', 'data_editor']],
    ['/customers', 'admin.customers', ['support', 'finance']],
    ['/billing', 'admin.billing', ['finance']],
    ['/content', 'admin.content', ['support']],
    ['/security', 'admin.security', []],
];

export default function AdminLayout({ children }: PropsWithChildren) {
    const { props, url } = usePage<Shared>();
    const { t } = useText();
    const role = props.admin?.admin_role ?? '';
    const allowed = areas.filter(([path, , roles]) => role === 'super_admin' || path === '' || roles.includes(role));
    const path = url.split('?')[0];

    return (
        <div className="min-h-dvh">
            <header className="border-b-4 border-gap bg-rail text-[#e8f0ec]">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-2 sm:px-6">
                    <span className="flex items-center gap-3">
                        <Brand small />
                        <strong className="rounded bg-gap px-2 text-sm text-sheet">{t('admin.badge')}</strong>
                    </span>
                    <span className="flex items-center gap-2 text-sm">
                        {props.admin?.name}
                        <ThemeButton />
                        <button type="button" className="min-h-11 px-2 font-medium" onClick={() => router.post(to('/admin/logout'))}>
                            {t('nav.logout')}
                        </button>
                    </span>
                </div>
                <nav className="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-2 pb-1 sm:px-4" aria-label={t('nav.main')}>
                    {allowed.map(([area, label]) => (
                        <Link
                            key={area}
                            href={to(`/admin${area}`)}
                            aria-current={(area === '' ? path === to('/admin') : path.startsWith(to(`/admin${area}`))) ? 'page' : undefined}
                            className="inline-flex min-h-11 items-center rounded px-3 whitespace-nowrap hover:bg-white/10 aria-[current=page]:bg-white/20"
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
