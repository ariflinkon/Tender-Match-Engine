import { Head, Link, usePage } from '@inertiajs/react';
import { TenderList } from '@/components/tender';
import { ButtonLink, Empty, Notice, Section, Title } from '@/components/ui';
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

export default function Dashboard({ rows, total, counts, closing, documents, completeness, unlock }: Props) {
    const { t, label, date, ago, num } = useText();
    const { freshness, company } = usePage<Shared>().props;
    const missing = Object.entries(completeness.sections).find(([, done]) => !done)?.[0];
    const mayEdit = company?.role !== 'member';

    return (
        <>
            <Head title={t('nav.today')} />
            <Title note={freshness?.checked_at ? t('data.checked', { ago: ago(freshness.checked_at) }) : t('data.never')}>
                {total > 0 ? t('dashboard.matches', { n: total }) : t('dashboard.title')}
            </Title>
            {freshness?.stale && (
                <Notice tone="gap" className="mb-6">
                    {t('data.stale')}
                </Notice>
            )}

            {(counts.closing > 0 || counts.amended > 0 || counts.expiring > 0) && (
                <ul className="sheet mb-8 divide-y divide-line sm:flex sm:divide-x sm:divide-y-0">
                    {(
                        [
                            ['closing', '/tenders?scope=tracked&sort=closing'],
                            ['amended', '/tenders?scope=tracked'],
                            ['expiring', '/documents'],
                        ] as const
                    )
                        .filter(([key]) => counts[key] > 0)
                        .map(([key, href]) => (
                            <li key={key} className="flex-1">
                                <Link href={to(href)} className="flex min-h-14 items-center gap-3 px-4 py-2 hover:bg-sunk">
                                    <span className="font-display text-2xl font-bold">{num(counts[key])}</span>
                                    <span className="leading-snug">{t(`dashboard.${key}`)}</span>
                                </Link>
                            </li>
                        ))}
                </ul>
            )}

            {completeness.percent < 100 && missing && mayEdit && (
                <section className="mb-8 grid gap-3 border-l-4 border-gecko pl-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="min-w-0">
                            <h2 className="text-lg">{t('dashboard.profile_at', { percent: completeness.percent })}</h2>
                            <p className="text-soft">
                                {unlock
                                    ? t('dashboard.unlock', { n: unlock.total, need: label('need', unlock.key) })
                                    : t('dashboard.next_part', { part: label('section', missing) })}
                            </p>
                        </div>
                        <ButtonLink look="plain" href={to(`/profile#${missing}`)}>
                            {t('dashboard.fill')}
                        </ButtonLink>
                    </div>
                    <div className="h-2 max-w-md rounded-sm bg-sunk" aria-hidden>
                        <div className="h-full rounded-sm bg-gecko" style={{ width: `${completeness.percent}%` }} />
                    </div>
                </section>
            )}

            {closing.length > 0 && (
                <Section title={t('dashboard.closing_title')}>
                    <TenderList rows={closing} />
                </Section>
            )}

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

            {documents.length > 0 && (
                <Section title={t('dashboard.expiring_title')}>
                    <ul className="sheet divide-y divide-line">
                        {documents.map((document) => (
                            <li key={document.id} className="flex flex-wrap justify-between gap-2 px-4 py-3">
                                <span className="font-medium">{document.label || label('paper', document.type)}</span>
                                <span className="text-gap">{t('documents.until', { date: date(document.expires_on) })}</span>
                            </li>
                        ))}
                    </ul>
                </Section>
            )}
        </>
    );
}
