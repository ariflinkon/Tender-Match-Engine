import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarPlus, ExternalLink, FileSearch } from 'lucide-react';
import { useState } from 'react';
import { Form } from '@/components/form';
import { type Guide, SubmissionGuide } from '@/components/guide';
import { Disclaimer, PredictedBar, TrackButton, VerdictTag } from '@/components/tender';
import { Button, ButtonAnchor, ButtonLink, Dialog, Facts, Notice, Section, Table, Tag } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Check, Shared, TenderDetail, Verdict } from '@/types';

interface Props {
    tender: TenderDetail;
    match: {
        id: number;
        score: number;
        factors: Record<string, { points: number; max: number; reason: string }>;
        verdict: Verdict;
        reason: string;
        document_type: string | null;
        rule_version: string | number | null;
        checks: Check[];
        at: string;
        reported: boolean;
    } | null;
    tracked: { id: number; stage: string } | null;
    guide: Guide | null;
    analyses: { id: number; verdict: Verdict | null; status: string; created_at: string }[];
    expiring: { id: number; type: string; label: string | null; expires_on: string }[];
}

const DATES = ['document_last_sale_at', 'meeting_at', 'security_last_at', 'closes_at', 'opens_at'] as const;

export default function Tender({ tender, match, guide, tracked, analyses, expiring }: Props) {
    const { t, num, label, money, short, date, time, left } = useText();
    const { company } = usePage<Shared>().props;
    const [reporting, setReporting] = useState(false);
    const missing = match?.checks.some((check) => check.status === 'missing');
    const predicted = match?.checks.some((check) => check.source !== 'notice');
    const stamp = (at: Date) => at.toISOString().replace(/[-:]|\.\d+/g, '');
    const google = `https://calendar.google.com/calendar/render?${new URLSearchParams({
        action: 'TEMPLATE',
        text: `${t('date.closes_at')}: ${tender.title}`.slice(0, 200),
        dates: `${stamp(new Date(tender.closes_at))}/${stamp(new Date(new Date(tender.closes_at).getTime() + 1_800_000))}`,
        details: `ID ${tender.external_id}\n${tender.official_url ?? ''}`,
    })}`;
    const change = (field: string, value: string | null) => {
        if (value === null) {
            return t('common.empty');
        }

        return field.endsWith('_at') ? time(value) : ['security_amount', 'document_price'].includes(field) ? money(value) : num(value);
    };

    return (
        <>
            <Head title={tender.title} />
            <header className="mb-6">
                <p className="mb-1.5 text-soft">{[tender.office, tender.district_text].filter(Boolean).join(' · ')}</p>
                <h1 className="max-w-4xl text-xl font-bold wrap-anywhere sm:text-3xl">{tender.title}</h1>
                <p className="mt-3 flex flex-wrap items-center gap-2">
                    <Tag>ID {tender.external_id}</Tag>
                    <Tag>{label('nature', tender.nature)}</Tag>
                    {tender.method && <Tag>{tender.method}</Tag>}
                    {tender.amendments > 0 && <Tag tone="gap">{t('tender.amended', { n: tender.amendments })}</Tag>}
                </p>
            </header>
            <div className="grid items-start gap-x-6 lg:grid-cols-[1fr_19rem]">
                <aside className="no-print mb-8 grid gap-4 lg:sticky lg:top-22 lg:order-last">
                    <div className="deep rounded-3xl p-5">
                        <p className="text-sm opacity-85">{t('date.closes_at')}</p>
                        <p className="mt-1 font-display text-3xl font-bold text-lime">{left(tender.closes_at)}</p>
                        <p>{time(tender.closes_at)}</p>
                        <dl className="mt-4 grid grid-cols-2 gap-3 border-t border-white/15 pt-4 text-sm">
                            <div>
                                <dt className="opacity-80">{t('fact.security')}</dt>
                                <dd className="font-semibold">
                                    {tender.security_amount ? money(tender.security_amount) : t('common.not_stated')}
                                </dd>
                            </div>
                            <div>
                                <dt className="opacity-80">{t('fact.estimate')}</dt>
                                <dd className="font-semibold">
                                    {tender.estimate
                                        ? `${tender.estimate_confidence === 'security_bound' ? `${t('estimate.at_least')} ` : ''}${short(tender.estimate)}`
                                        : t('common.not_stated')}
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <div className="sheet grid gap-2 p-4">
                        {tender.live && tender.nature === 'Works' && (
                            <ButtonLink href={to(`/tenders/${tender.id}/analysis`)}>
                                <FileSearch className="size-5 shrink-0" aria-hidden />
                                {t('tender.analyse')}
                            </ButtonLink>
                        )}
                        {tender.official_url && (
                            <ButtonAnchor look="plain" href={tender.official_url} target="_blank" rel="noreferrer">
                                {t('tender.official')}
                                <ExternalLink className="size-4 shrink-0" aria-hidden />
                            </ButtonAnchor>
                        )}
                        <TrackButton row={{ ...tender, tracked: tracked !== null }} />
                        {tracked && (
                            <Link className="link px-2" href={to(`/pipeline/${tracked.id}`)}>
                                {t('nav.pipeline')}: {label('stage', tracked.stage)}
                            </Link>
                        )}
                        {tender.live && (
                            <div className="mt-1 border-t border-line pt-3">
                                <p className="mb-1 flex items-center gap-2 px-2 text-sm font-semibold">
                                    <CalendarPlus className="size-4" aria-hidden />
                                    {t('calendar.add')}
                                </p>
                                <span className="flex flex-wrap">
                                    <ButtonAnchor look="quiet" href={google} target="_blank" rel="noreferrer">
                                        Google
                                    </ButtonAnchor>
                                    <ButtonAnchor look="quiet" href={to(`/tenders/${tender.id}/calendar`)}>
                                        {t('calendar.file')}
                                    </ButtonAnchor>
                                </span>
                            </div>
                        )}
                    </div>
                </aside>
                <div className="min-w-0">
                    {!tender.live && (
                        <Notice tone="gap" className="mb-6">
                            {t('tender.closed')}
                        </Notice>
                    )}
                    {expiring.length > 0 && tender.live && (
                        <Notice tone="gap" className="mb-6">
                            {t('tender.papers_expire', {
                                list: expiring.map((item) => item.label || label('paper', item.type)).join(', '),
                            })}{' '}
                            <Link className="link" href={to('/documents')}>
                                {t('nav.documents')}
                            </Link>
                        </Notice>
                    )}

                    {match ? (
                        <Section title={t('tender.verdict')}>
                            <div className="sheet p-4 sm:p-6">
                                <VerdictTag verdict={match.verdict} />
                                <p className="mt-3 max-w-2xl text-lg">{label('reason', match.reason)}</p>
                                {match.checks.length > 0 && (
                                    <>
                                        <div className="mt-6 grid gap-6">
                                            {match.checks.map((check) => (
                                                <PredictedBar key={check.key} check={check} />
                                            ))}
                                        </div>
                                        <p className="mt-5 text-sm text-soft">
                                            {predicted
                                                ? t('tender.predicted_note', { type: match.document_type ?? '' })
                                                : t('tender.stated_note')}
                                        </p>
                                    </>
                                )}
                                {missing && (
                                    <p className="mt-4">
                                        <Link className="link" href={to('/profile')}>
                                            {t('tender.fill_profile')}
                                        </Link>
                                    </p>
                                )}
                                <details className="mt-5 border-t border-line pt-3">
                                    <summary className="min-h-11 cursor-pointer py-2 font-medium">
                                        {t('tender.why_score', { score: match.score })}
                                    </summary>
                                    <Table
                                        head={[t('tender.factor'), t('tender.points'), t('tender.reason')]}
                                        rows={Object.entries(match.factors).map(([key, factor]) => [
                                            label('factor', key),
                                            num(`${factor.points}/${factor.max}`),
                                            label('why', factor.reason),
                                        ])}
                                    />
                                    <p className="mt-2 text-sm text-soft">
                                        {t('tender.rules', { version: match.rule_version ?? '', at: time(match.at) })}
                                    </p>
                                </details>
                                <div className="mt-2">
                                    {match.reported ? (
                                        <p className="text-sm text-soft">{t('tender.reported')}</p>
                                    ) : (
                                        <Button look="quiet" className="-ml-4" onClick={() => setReporting(true)}>
                                            {t('tender.report')}
                                        </Button>
                                    )}
                                </div>
                                <Disclaimer />
                            </div>
                        </Section>
                    ) : (
                        <Notice className="mb-8">{t(tender.nature === 'Works' ? 'tender.not_read' : 'tender.not_works')}</Notice>
                    )}

                    {guide && <SubmissionGuide guide={guide} tender={tender.id} live={tender.live} readOnly={!!company?.readOnly} />}

                    {analyses.length > 0 && (
                        <Section title={t('tender.analyses')}>
                            <ul className="sheet divide-y divide-line">
                                {analyses.map((item) => (
                                    <li key={item.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                                        <Link className="link" href={to(`/analyses/${item.id}`)}>
                                            {time(item.created_at)}
                                        </Link>
                                        {item.verdict ? <VerdictTag verdict={item.verdict} /> : <Tag>{t('analysis.unfinished')}</Tag>}
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    )}

                    <Section title={t('tender.dates')}>
                        <Facts
                            rows={DATES.map((field) => [t(`date.${field}`), tender[field] ? time(tender[field]) : t('common.not_stated')])}
                        />
                        <p className="mt-2 text-sm text-soft">{t('tender.dates_note')}</p>
                    </Section>

                    <Section title={t('tender.facts')} note={t('tender.source_note')}>
                        <Facts
                            rows={[
                                [t('fact.reference'), tender.reference],
                                [
                                    t('fact.method'),
                                    tender.method &&
                                        `${label('method', tender.method)}${tender.method_label ? ` (${tender.method_label})` : ''}`,
                                ],
                                [t('fact.organisation'), tender.organisation],
                                [t('fact.office'), tender.office],
                                [t('fact.app'), [tender.app_id, tender.package_no].filter(Boolean).join(' · ')],
                                [
                                    t('fact.estimate'),
                                    tender.estimate
                                        ? `${tender.estimate_confidence === 'security_bound' ? `${t('estimate.at_least')} ` : ''}${money(tender.estimate)} (${label('confidence', tender.estimate_confidence)})`
                                        : t('common.not_stated'),
                                ],
                                [t('fact.security'), tender.security_amount ? money(tender.security_amount) : t('common.not_stated')],
                                [t('fact.price'), tender.document_price ? money(tender.document_price) : t('common.not_stated')],
                                [
                                    t('fact.duration'),
                                    tender.duration_months ? t('common.months', { n: tender.duration_months }) : t('common.not_stated'),
                                ],
                                [t('fact.valid_until'), tender.valid_until && date(tender.valid_until)],
                                [t('fact.work_types'), tender.work_types.map((code) => label('work', code)).join(', ')],
                                [t('fact.eligibility'), tender.eligibility_excerpt],
                            ]}
                        />
                    </Section>

                    {tender.lots.length > 1 && (
                        <Section title={t('tender.lots')}>
                            <Table
                                head={[t('fact.lot'), t('fact.location'), t('fact.security')]}
                                rows={tender.lots.map((lot) => [
                                    `${num(lot.lot_no)}. ${lot.title}`,
                                    lot.location,
                                    lot.security_amount ? money(lot.security_amount) : t('common.not_stated'),
                                ])}
                            />
                        </Section>
                    )}

                    {tender.versions.length > 0 && (
                        <Section title={t('tender.history')}>
                            <ol className="grid gap-4">
                                {tender.versions.map((version) => (
                                    <li key={version.version}>
                                        <h3 className="mb-2 text-base">
                                            {t('tender.version', { n: version.version, at: time(version.at) })}
                                        </h3>
                                        <Table
                                            head={[t('tender.field'), t('tender.before'), t('tender.after')]}
                                            rows={version.changes.map((item) => [
                                                label('date', item.field) === item.field
                                                    ? label('fact', item.field)
                                                    : label('date', item.field),
                                                <del key="old">{change(item.field, item.old)}</del>,
                                                <ins key="new" className="font-semibold no-underline">
                                                    {change(item.field, item.new)}
                                                </ins>,
                                            ])}
                                        />
                                    </li>
                                ))}
                            </ol>
                        </Section>
                    )}
                </div>
            </div>

            <Dialog title={t('tender.report')} open={reporting} onClose={() => setReporting(false)}>
                <Form
                    action={`/tenders/${tender.id}/report`}
                    submit={t('common.send')}
                    fields={[{ name: 'note', label: t('tender.report_note'), type: 'textarea' }]}
                    onDone={() => setReporting(false)}
                />
            </Dialog>
        </>
    );
}
