import { Link, router, usePage } from '@inertiajs/react';
import {
    Bell,
    Building2,
    Calculator,
    ClipboardList,
    CreditCard,
    FileClock,
    Home,
    ListFilter,
    LogOut,
    Menu,
    Settings,
    Users,
} from 'lucide-react';
import { type PropsWithChildren, useState } from 'react';
import { Dialog, Notice } from '@/components/ui';
import { Brand, Flash, LanguageButton, ThemeButton } from '@/layouts/shared';
import { type Key, useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

type Item = { href: string; label: Key; icon: typeof Home; roles?: string[] };

const main: Item[] = [
    { href: '/dashboard', label: 'nav.today', icon: Home },
    { href: '/tenders', label: 'nav.tenders', icon: ListFilter },
    { href: '/pipeline', label: 'nav.pipeline', icon: ClipboardList },
    { href: '/alerts', label: 'nav.alerts', icon: Bell },
];
const more: Item[] = [
    { href: '/profile', label: 'nav.profile', icon: Building2, roles: ['owner', 'manager'] },
    { href: '/documents', label: 'nav.documents', icon: FileClock },
    { href: '/capacity', label: 'nav.capacity', icon: Calculator },
    { href: '/team', label: 'nav.team', icon: Users, roles: ['owner'] },
    { href: '/billing', label: 'nav.billing', icon: CreditCard, roles: ['owner'] },
    { href: '/settings/account', label: 'nav.settings', icon: Settings },
];

export default function AppLayout({ children }: PropsWithChildren) {
    const { props, url } = usePage<Shared>();
    const { t, num, left } = useText();
    const [open, setOpen] = useState(false);
    const { company, unread, announcement } = props;
    const extra = more.filter((item) => !item.roles || (company && item.roles.includes(company.role)));
    const active = (href: string): boolean => url.startsWith(to(href));

    const entry = (item: Item, wide = true) => (
        <Link
            key={item.href}
            href={to(item.href)}
            onClick={() => setOpen(false)}
            aria-current={active(item.href) ? 'page' : undefined}
            className={
                wide
                    ? 'relative flex min-h-11 items-center gap-3 rounded-md px-3 font-medium hover:bg-current/10 aria-[current=page]:bg-current/15'
                    : 'relative flex min-h-14 flex-1 flex-col items-center justify-center gap-0.5 text-xs font-medium aria-[current=page]:text-teal'
            }
        >
            <item.icon className="size-5 shrink-0" aria-hidden />
            {t(item.label)}
            {item.href === '/alerts' && unread > 0 && (
                <span
                    className={`rounded-full bg-gap px-1.5 text-xs leading-5 font-bold text-sheet ${wide ? 'ml-auto' : 'absolute top-1 left-1/2 ml-1'}`}
                >
                    {num(unread > 99 ? '99+' : unread)}
                </span>
            )}
        </Link>
    );
    const footer = (
        <>
            {company && company.all.length > 1 && (
                <label className="block text-sm">
                    {t('nav.company')}
                    <select
                        className="field mt-1"
                        value={company.id}
                        onChange={(event) => router.post(to(`/companies/${event.target.value}/switch`))}
                    >
                        {company.all.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            <div className="flex items-center justify-between">
                <LanguageButton />
                <ThemeButton />
                <button
                    type="button"
                    onClick={() => router.post(to('/logout'))}
                    className="inline-flex min-h-11 items-center gap-2 rounded px-3 hover:bg-current/10"
                >
                    <LogOut className="size-5" aria-hidden />
                    {t('nav.logout')}
                </button>
            </div>
        </>
    );

    return (
        <div className="min-h-dvh lg:grid lg:grid-cols-[16.5rem_1fr]">
            <a href="#content" className="sr-only focus:not-sr-only focus:fixed focus:z-50 focus:bg-sheet focus:p-3">
                {t('nav.skip')}
            </a>
            <aside className="no-print sticky top-0 hidden h-dvh flex-col gap-1 overflow-y-auto bg-rail p-4 text-[#e8f0ec] lg:flex">
                <div className="mb-5 px-2 pt-1">
                    <Brand />
                    {company && <p className="mt-2 text-sm opacity-80">{company.name}</p>}
                </div>
                <nav className="grid gap-1" aria-label={t('nav.main')}>
                    {main.map((item) => entry(item))}
                    <hr className="my-3 border-white/20" />
                    {extra.map((item) => entry(item))}
                </nav>
                <div className="mt-auto grid gap-2 pt-6">{footer}</div>
            </aside>

            <div className="min-w-0 pb-24 lg:pb-0">
                <header className="no-print flex items-center justify-between bg-rail px-4 py-2 text-[#e8f0ec] lg:hidden">
                    <Link href={to('/dashboard')}>
                        <Brand small />
                    </Link>
                    <ThemeButton />
                </header>
                <main id="content" className="mx-auto max-w-5xl px-4 py-6 sm:px-6 lg:px-8 lg:py-9">
                    {company?.readOnly && (
                        <Notice tone="gap" className="mb-5">
                            {t('access.read_only')}{' '}
                            {company.role === 'owner' && (
                                <Link className="link" href={to('/billing')}>
                                    {t('access.see_plans')}
                                </Link>
                            )}
                        </Notice>
                    )}
                    {company?.access.state === 'trial' && company.access.ends_at && url.startsWith(to('/dashboard')) && (
                        <Notice className="mb-5">{t('access.trial', { left: left(company.access.ends_at) })}</Notice>
                    )}
                    {company?.access.state === 'grace' && (
                        <Notice tone="gap" className="mb-5">
                            {t('access.grace')}
                        </Notice>
                    )}
                    {announcement && url.startsWith(to('/dashboard')) && (
                        <Notice className="mb-5">
                            <strong className="font-semibold">{announcement.title}</strong> {announcement.body}
                        </Notice>
                    )}
                    <Flash />
                    {children}
                </main>
            </div>

            <nav
                className="no-print fixed inset-x-0 bottom-0 z-20 flex border-t border-line bg-sheet pb-[env(safe-area-inset-bottom)] lg:hidden"
                aria-label={t('nav.main')}
            >
                {main.map((item) => entry(item, false))}
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="flex min-h-14 flex-1 flex-col items-center justify-center gap-0.5 text-xs font-medium"
                >
                    <Menu className="size-5" aria-hidden />
                    {t('nav.more')}
                </button>
            </nav>
            <Dialog title={company?.name ?? t('nav.more')} open={open} onClose={() => setOpen(false)}>
                <nav className="mb-4 grid gap-1">{extra.map((item) => entry(item))}</nav>
                <div className="grid gap-3 border-t border-line pt-3">{footer}</div>
            </Dialog>
        </div>
    );
}
