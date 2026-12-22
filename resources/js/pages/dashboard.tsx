import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, CalendarClock, FileClock, PencilRuler, RefreshCw } from 'lucide-react';
import { TenderList } from '@/components/tender';
import { ButtonLink, Empty, Notice, Section } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared, TenderRow } from '@/types';

interface Props {
    rows: TenderRow[];
    total: number;
    counts: { closing: number; amended: number; expiring: number };
    closing: TenderRow[];
    documents: { id: number; type: string; label: string | null; expires_on: string }[];
    completeness: { percent: number; sections: Record<string, boolean> };
    unlock: { key: string; total: number } | null;
}

const TILES = [
    ['closing', '/tenders?scope=tracked&sort=closing', CalendarClock],
    ['amended', '/tenders?scope=tracked', RefreshCw],
    ['expiring', '/documents', FileClock],
] as const;

export default function Dashboard({ rows, total, counts, closing, documents, completeness, unlock }: Props) {
    const { t, label, date, time, ago, num, left } = useText();
    const { freshness, company, auth } = usePage<Shared>().props;
    const missing = Object.entries(completeness.sections).find(([, done]) => !done)?.[0];
    const mayEdit = company?.role !== 'member';

    return (
        <>
            <Head title={t('nav.today')} />
            <section className="deep mb-5 rounded-3xl p-6 sm:p-8">
                <p className="opacity-85">
                    {t('dashboard.hello', { name: auth.user?.name ?? '' })} · {date(new Date().toISOString())}
                </p>
                <h1 className="mt-2 max-w-2xl text-2xl font-bold sm:text-4xl">
                    {total > 0 ? t('dashboard.matches', { n: total }) : t('dashboard.title')}
                </h1>
                <div className="mt-6 flex flex-wrap items-center gap-x-5 gap-y-3">
                    <Link
                        href={to(total > 0 ? '/tenders' : '/tenders?scope=all')}
                        className="inline-flex min-h-12 items-center gap-2 rounded-xl bg-lime px-5 font-semibold text-rail hover:brightness-95"
                    >
                        {t(total > 0 ? 'dashboard.open_list' : 'dashboard.browse')}
                        <ArrowRight className="size-5" aria-hidden />
                    </Link>
                    <span className="text-sm opacity-85">
                        {freshness?.checked_at ? t('data.checked', { ago: ago(freshness.checked_at) }) : t('data.never')}
                    </span>
                </div>
            </section>
            {freshness?.stale && (
                <Notice tone="gap" className="mb-5">
                    {t('data.stale')}
                </Notice>
            )}
            <ul className="mb-8 grid gap-3 sm:grid-cols-3">
                {TILES.map(([key, href, Icon]) => (
                    <li key={key}>
                        <Link
                            href={to(href)}
                            className="sheet flex h-full items-center gap-4 p-4 transition-colors hover:border-teal sm:p-5"
                        >
                            <span
                                className={`grid size-12 shrink-0 place-items-center rounded-2xl ${counts[key] > 0 ? 'bg-gap-wash text-gap' : 'bg-note-wash text-teal'}`}
                            >
                                <Icon className="size-6" aria-hidden />
                            </span>
                            <span>
                                <span className="block font-display text-3xl leading-none font-bold">{num(counts[key])}</span>
                                <span className="mt-1 block text-sm leading-snug text-soft">{t(`dashboard.${key}`)}</span>
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>

            <div className="grid items-start gap-x-6 xl:grid-cols-[1fr_20rem]">
                <Section
                    title={t('dashboard.best')}
                    actions={
                        total > rows.length && (
                            <Link className="link" href={to('/tenders')}>
                                {t('dashboard.see_all', { n: total })}
                            </Link>
                        )
                    }
                >
                    {rows.length > 0 ? (
                        <TenderList rows={rows} />
                    ) : (
                        <Empty
                            title={t('dashboard.none')}
                            action={
                                <>
                                    {mayEdit && <ButtonLink href={to('/profile#preferences')}>{t('dashboard.widen')}</ButtonLink>}
                                    <ButtonLink look="plain" href={to('/tenders?scope=all')}>
                                        {t('dashboard.browse')}
                                    </ButtonLink>
                                </>
                            }
                        >
                            {t('dashboard.none_note')}
                        </Empty>
                    )}
                </Section>
                <div className="grid gap-5 max-xl:order-first max-xl:mb-8 md:max-xl:grid-cols-2">
                    {completeness.percent < 100 && missing && mayEdit && (
                        <section className="sheet p-5">
                            <h2 className="flex items-center gap-2 text-lg">
                                <PencilRuler className="size-5 text-teal" aria-hidden />
                                {t('dashboard.profile_at', { percent: completeness.percent })}
                            </h2>
                            <div className="my-3 h-2.5 overflow-hidden rounded-full bg-sunk" aria-hidden>
                                <div className="h-full rounded-full bg-gecko" style={{ width: `${completeness.percent}%` }} />
                            </div>
                            <p className="text-soft">
                                {unlock
                                    ? t('dashboard.unlock', { n: unlock.total, need: label('need', unlock.key) })
                                    : t('dashboard.next_part', { part: label('section', missing) })}
                            </p>
                            <ButtonLink look="plain" className="mt-4 w-full" href={to(`/profile#${missing}`)}>
                                {t('dashboard.fill')}
                            </ButtonLink>
                        </section>
                    )}
                    <section className="sheet p-5">
                        <h2 className="text-lg">{t('dashboard.closing_title')}</h2>
                        {closing.length > 0 ? (
                            <ol className="mt-3 grid gap-4 border-l-2 border-line pl-4">
                                {closing.map((row) => (
                                    <li
                                        key={row.id}
                                        className="relative before:absolute before:top-2 before:-left-[1.36rem] before:size-2.5 before:rounded-full before:bg-gecko"
                                    >
                                        <p className="text-sm font-semibold text-gap">
                                            {left(row.closes_at)} <span className="font-normal text-soft">· {time(row.closes_at)}</span>
                                        </p>
                                        <Link
                                            href={to(`/tenders/${row.id}`)}
                                            className="line-clamp-2 font-medium wrap-anywhere hover:underline"
                                        >
                                            {row.title}
                                        </Link>
                                    </li>
                                ))}
                            </ol>
                        ) : (
                            <p className="mt-1 text-soft">{t('dashboard.no_dates')}</p>
                        )}
                    </section>
                    {documents.length > 0 && (
                        <section className="sheet p-5">
                            <h2 className="text-lg">{t('dashboard.expiring_title')}</h2>
                            <ul className="mt-2 divide-y divide-line">
                                {documents.map((document) => (
                                    <li key={document.id} className="py-2.5">
                                        <span className="block font-medium">{document.label || label('paper', document.type)}</span>
                                        <span className="text-sm text-gap">
                                            {t('documents.until', { date: date(document.expires_on) })}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </div>
            </div>
        </>
    );
}
