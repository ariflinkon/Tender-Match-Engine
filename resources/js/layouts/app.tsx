import { Link, router, usePage } from '@inertiajs/react';
import {
    Bell,
    Building2,
    Calculator,
    ClipboardList,
    Crown,
    ExternalLink,
    FileClock,
    Home,
    ListFilter,
    LogOut,
    Menu,
    Search,
    Settings,
    Users,
} from 'lucide-react';
import { type FormEvent, type PropsWithChildren, useState } from 'react';
import { Dialog, Notice } from '@/components/ui';
import { Brand } from '@/components/brand';
import { Flash, LanguageButton, ThemeButton } from '@/layouts/shared';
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
    { href: '/plan', label: 'nav.plan', icon: Crown, roles: ['owner'] },
    { href: '/settings/account', label: 'nav.settings', icon: Settings },
];

/** The customer's own panel. It has no part of the website's menu or footer. */
export default function AppLayout({ children }: PropsWithChildren) {
    const { props, url } = usePage<Shared>();
    const { t, num, left } = useText();
    const [open, setOpen] = useState(false);
    const { company, unread, announcement, auth, site } = props;
    const extra = more.filter((item) => !item.roles || (company && item.roles.includes(company.role)));
    const active = (href: string): boolean => url.startsWith(to(href));

    const count = (className: string) =>
        unread > 0 && (
            <span className={`rounded-full bg-lime px-1.5 text-xs leading-5 font-bold text-rail ${className}`}>
                {num(unread > 99 ? '99+' : unread)}
            </span>
        );
    const entry = (item: Item) => (
        <Link
            key={item.href}
            href={to(item.href)}
            onClick={() => setOpen(false)}
            aria-current={active(item.href) ? 'page' : undefined}
            className="flex min-h-11 items-center gap-3 rounded-xl px-3 font-medium transition-colors hover:bg-current/10 aria-[current=page]:bg-lime aria-[current=page]:text-rail"
        >
            <item.icon className="size-5 shrink-0" aria-hidden />
            {t(item.label)}
            {item.href === '/alerts' && !active('/alerts') && count('ml-auto')}
        </Link>
    );
    const plan = company && (
        <div className="rounded-2xl border border-current/15 bg-current/5 p-4">
            <p className="flex items-center gap-2 font-semibold">
                <Crown className="size-4 text-lime" aria-hidden />
                {company.access.plan ?? t('plan.none')}
            </p>
            <p className="mt-0.5 text-sm opacity-80">
                {company.access.state === 'read_only' || !company.access.ends_at
                    ? t('access_state.read_only')
                    : `${t(`access_state.${company.access.state}`)}: ${left(company.access.ends_at)}`}
            </p>
            {company.role === 'owner' && company.access.state !== 'active' && (
                <Link
                    href={to('/plan')}
                    onClick={() => setOpen(false)}
                    className="mt-3 flex min-h-11 items-center justify-center rounded-xl bg-lime px-3 font-semibold text-rail hover:brightness-95"
                >
                    {t('plan.choose')}
                </Link>
            )}
        </div>
    );
    const companies = company && company.all.length > 1 && (
        <label className="block text-sm">
            <span className="sr-only">{t('nav.company')}</span>
            <select className="field" value={company.id} onChange={(event) => router.post(to(`/companies/${event.target.value}/switch`))}>
                {company.all.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </select>
        </label>
    );
    const account = (
        <>
            <a href={`${site}/account`} className="flex min-h-11 items-center gap-3 rounded-lg px-3 hover:bg-sunk">
                <ExternalLink className="size-5" aria-hidden />
                {t('nav.account')}
            </a>
            <button
                type="button"
                onClick={() => router.post(to('/logout'))}
                className="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 hover:bg-sunk"
            >
                <LogOut className="size-5" aria-hidden />
                {t('nav.logout')}
            </button>
        </>
    );
    const search = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const text = String(new FormData(event.currentTarget).get('q') ?? '').trim();
        router.get(to('/tenders'), text ? { scope: 'all', q: text } : { scope: 'all' });
    };

    return (
        <div className="min-h-dvh lg:grid lg:grid-cols-[17.5rem_1fr]">
            <a href="#content" className="sr-only focus:not-sr-only focus:fixed focus:z-50 focus:bg-sheet focus:p-3">
                {t('nav.skip')}
            </a>
            <aside className="no-print deep sticky top-0 hidden h-dvh flex-col gap-1 overflow-y-auto p-4 lg:flex">
                <Link href={to('/dashboard')} className="mb-6 rounded-lg px-2 pt-2">
                    <Brand ground="dark" />
                </Link>
                {companies && <div className="mb-4 text-ink">{companies}</div>}
                <nav className="grid gap-1" aria-label={t('nav.main')}>
                    {main.map(entry)}
                    <hr className="my-3 border-white/15" />
                    {extra.map(entry)}
                </nav>
                <div className="mt-auto pt-6">{plan}</div>
            </aside>

            <div className="min-w-0 pb-24 lg:pb-0">
                <header className="no-print deep flex items-center justify-between px-4 py-2.5 lg:hidden">
                    <Link href={to('/dashboard')} className="rounded-lg">
                        <Brand ground="dark" />
                    </Link>
                    <ThemeButton />
                </header>
                <header className="no-print sticky top-0 z-20 hidden items-center gap-3 border-b border-line bg-paper/90 px-8 py-3 backdrop-blur lg:flex">
                    <form onSubmit={search} role="search" className="relative w-full max-w-md">
                        <Search className="pointer-events-none absolute top-3.5 left-3.5 size-5 text-soft" aria-hidden />
                        <input type="search" name="q" className="field pl-11" aria-label={t('nav.search')} placeholder={t('nav.search')} />
                    </form>
                    <span className="ml-auto flex items-center gap-1">
                        <LanguageButton />
                        <ThemeButton />
                        <Link
                            href={to('/alerts')}
                            aria-label={t('nav.alerts')}
                            className="relative inline-flex size-11 items-center justify-center rounded-lg hover:bg-current/10"
                        >
                            <Bell className="size-5" aria-hidden />
                            {count('absolute -top-0.5 -right-0.5')}
                        </Link>
                    </span>
                    <details className="group relative">
                        <summary className="flex min-h-11 cursor-pointer list-none items-center gap-3 rounded-xl px-2 hover:bg-current/5 [&::-webkit-details-marker]:hidden">
                            <span
                                aria-hidden
                                className="grid size-9 place-items-center rounded-full bg-teal font-display font-bold text-on-teal"
                            >
                                {Array.from(auth.user?.name ?? '')[0]}
                            </span>
                            <span className="grid max-w-44 text-left leading-tight">
                                <span className="truncate font-semibold">{auth.user?.name}</span>
                                <span className="truncate text-sm text-soft">{company?.name}</span>
                            </span>
                        </summary>
                        <div className="sheet absolute right-0 mt-2 w-64 p-2">{account}</div>
                    </details>
                </header>
                <main id="content" className="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                    {company?.readOnly && !url.startsWith(to('/plan')) && (
                        <Notice tone="gap" className="mb-5">
                            {t('access.read_only')}{' '}
                            {company.role === 'owner' && (
                                <Link className="link" href={to('/plan')}>
                                    {t('access.see_plans')}
                                </Link>
                            )}
                        </Notice>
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
                {main.map((item) => (
                    <Link
                        key={item.href}
                        href={to(item.href)}
                        aria-current={active(item.href) ? 'page' : undefined}
                        className="group relative flex min-h-15 flex-1 flex-col items-center justify-center gap-0.5 text-xs font-medium text-soft aria-[current=page]:text-ink"
                    >
                        <span className="rounded-full px-3 py-0.5 group-aria-[current=page]:bg-lime group-aria-[current=page]:text-rail">
                            <item.icon className="size-5" aria-hidden />
                        </span>
                        {t(item.label)}
                        {item.href === '/alerts' && count('absolute top-1 left-1/2 ml-2')}
                    </Link>
                ))}
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="flex min-h-15 flex-1 flex-col items-center justify-center gap-0.5 text-xs font-medium text-soft"
                >
                    <span className="px-3 py-0.5">
                        <Menu className="size-5" aria-hidden />
                    </span>
                    {t('nav.more')}
                </button>
            </nav>
            <Dialog title={company?.name ?? t('nav.more')} open={open} onClose={() => setOpen(false)}>
                {companies}
                <nav className="my-3 grid gap-1" aria-label={t('nav.more')}>
                    {extra.map(entry)}
                </nav>
                <div className="deep rounded-2xl">{plan}</div>
                <div className="mt-3 grid gap-1 border-t border-line pt-3">
                    {account}
                    <LanguageButton />
                </div>
            </Dialog>
        </div>
    );
}
