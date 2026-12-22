import { Head, router } from '@inertiajs/react';
import { VerdictTag } from '@/components/tender';
import { Button, Facts, Notice, Section, Table, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { TenderDetail, Verdict } from '@/types';

interface Props {
    match: {
        id: number;
        score: number;
        factors: Record<string, { points: number; max: number; reason: string }>;
        verdict: Verdict;
        reason: string;
        document_type: string | null;
        rule_version: number | string;
        input_hash: string;
        report_note: string | null;
        reported: boolean;
        company: string;
        checks: {
            key: string;
            clause: string | null;
            min: string | null;
            max: string | null;
            status: string;
            source: string;
            confidence: string | null;
        }[];
    };
    phrases: { work_type_code: string; phrase: string; from_category: boolean }[];
    tender: TenderDetail;
}

export default function Match({ match, phrases, tender }: Props) {
    const { t, num, label, money } = useText();

    return (
        <>
            <Head title={t('admin.matches')} />
            <Title note={match.company}>{tender.title}</Title>
            {match.report_note && (
                <Notice tone="gap" className="mb-6">
                    <p>{match.report_note}</p>
                    {match.reported && (
                        <Button look="plain" className="mt-3" onClick={() => router.post(to(`/admin/matches/${match.id}/close`))}>
                            {t('admin.close_report')}
                        </Button>
                    )}
                </Notice>
            )}
            <Section title={t('tender.verdict')}>
                <VerdictTag verdict={match.verdict} />
                <div className="mt-4">
                    <Facts
                        rows={[
                            [t('tender.reason'), label('reason', match.reason)],
                            [t('tender.match'), num(match.score)],
                            [t('analysis.type'), match.document_type],
                            [t('admin.rule_version'), num(match.rule_version)],
                            [
                                t('admin.input'),
                                <span key="hash" className="font-mono text-sm">
                                    {match.input_hash}
                                </span>,
                            ],
                            [
                                t('fact.estimate'),
                                tender.estimate && `${money(tender.estimate)} (${label('confidence', tender.estimate_confidence)})`,
                            ],
                        ]}
                    />
                </div>
            </Section>
            <Section title={t('admin.checks')} note={t('admin.figures_hidden')}>
                <Table
                    empty={t('common.none')}
                    head={[t('tender.field'), t('admin.clause'), t('gap.need'), t('admin.state'), t('admin.source')]}
                    rows={match.checks.map((check) => [
                        label('need', check.key),
                        check.clause,
                        check.min && `${money(check.min)} – ${money(check.max ?? check.min)}`,
                        label('check', check.status),
                        label('source', check.source),
                    ])}
                />
            </Section>
            <Section title={t('tender.factor')}>
                <Table
                    head={[t('tender.factor'), t('tender.points'), t('tender.reason')]}
                    rows={Object.entries(match.factors).map(([key, factor]) => [
                        label('factor', key),
                        num(`${factor.points}/${factor.max}`),
                        label('why', factor.reason),
                    ])}
                />
            </Section>
            <Section title={t('admin.phrases')}>
                <Table
                    empty={t('admin.unclassified')}
                    head={[t('filter.work_type'), t('admin.phrase'), t('admin.source')]}
                    rows={phrases.map((item) => [
                        label('work', item.work_type_code),
                        item.phrase,
                        t(item.from_category ? 'admin.from_category' : 'admin.from_title'),
                    ])}
                />
            </Section>
        </>
    );
}
