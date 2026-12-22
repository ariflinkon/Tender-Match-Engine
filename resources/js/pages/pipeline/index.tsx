import { Head, Link, router } from '@inertiajs/react';
import { Estimate } from '@/components/tender';
import { ButtonAnchor, ButtonLink, Empty, Section, Tag, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { TenderRow } from '@/types';

interface Item {
    id: number;
    stage: string;
    decision: string | null;
    outcome: string | null;
    security_deadline: string | null;
    owner: string | null;
    tender: TenderRow;
}

export default function Pipeline({ stages, items, canExport }: { stages: string[]; items: Item[]; canExport: boolean }) {
    const { t, label, time, left } = useText();

    return (
        <>
            <Head title={t('nav.pipeline')} />
            <Title
                note={t('pipeline.note')}
                actions={
                    canExport &&
                    items.length > 0 && (
                        <ButtonAnchor look="plain" href={to('/pipeline/export')}>
                            {t('pipeline.export')}
                        </ButtonAnchor>
                    )
                }
            >
                {t('nav.pipeline')}
            </Title>
            {items.length === 0 ? (
                <Empty title={t('pipeline.none')} action={<ButtonLink href={to('/tenders')}>{t('nav.tenders')}</ButtonLink>}>
                    {t('pipeline.none_note')}
                </Empty>
            ) : (
                stages
                    .map((stage) => [stage, items.filter((item) => item.stage === stage)] as const)
                    .filter(([, list]) => list.length > 0)
                    .map(([stage, list]) => (
                        <Section key={stage} title={`${label('stage', stage)} (${t('gap.count', { n: list.length })})`}>
                            <ul className="sheet divide-y divide-line">
                                {list.map((item) => (
                                    <li key={item.id} className="grid gap-3 p-4 md:grid-cols-[1fr_12rem] md:items-start">
                                        <div className="min-w-0">
                                            <Link
                                                href={to(`/pipeline/${item.id}`)}
                                                className="font-display text-lg leading-snug font-semibold wrap-anywhere hover:underline"
                                            >
                                                {item.tender.title}
                                            </Link>
                                            <p className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1">
                                                <Estimate row={item.tender} />
                                                <span>{left(item.tender.closes_at)}</span>
                                                {item.owner && <span className="text-soft">{item.owner}</span>}
                                                {item.decision && (
                                                    <Tag tone={item.decision === 'go' ? 'good' : 'stop'}>
                                                        {label('decision', item.decision)}
                                                    </Tag>
                                                )}
                                                {item.outcome && <Tag>{label('outcome', item.outcome)}</Tag>}
                                            </p>
                                            {item.tender.live && item.security_deadline && (
                                                <p className="mt-1 text-sm text-soft">
                                                    {t('pipeline.deposit_by', { at: time(item.security_deadline) })}
                                                </p>
                                            )}
                                        </div>
                                        <select
                                            className="field"
                                            aria-label={t('pipeline.stage')}
                                            value={item.stage}
                                            onChange={(event) =>
                                                router.patch(
                                                    to(`/pipeline/${item.id}`),
                                                    { stage: event.target.value },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {stages.map((value) => (
                                                <option key={value} value={value}>
                                                    {label('stage', value)}
                                                </option>
                                            ))}
                                        </select>
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    ))
            )}
        </>
    );
}
