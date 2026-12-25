import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Disclaimer, Estimate, VerdictTag } from '@/components/tender';
import { Button, Facts } from '@/components/ui';
import { Brand } from '@/components/brand';
import { useText } from '@/lib/i18n';
import { type ResultCheck, ResultLine } from '@/components/result';
import type { TenderDetail, Verdict } from '@/types';

interface Props {
    company: string;
    tender: TenderDetail;
    analysis: { id: number; document_type: string; verdict: Verdict | null; result: { checks: ResultCheck[] } | null; at: string };
}

/** Made for paper. The browser's print dialog saves it as a PDF, with correct Bangla letters. */
export default function Report({ company, tender, analysis }: Props) {
    const { t, label, time, money } = useText();

    return (
        <main className="mx-auto max-w-3xl px-5 py-8">
            <Head title={t('report.title')} />
            <div className="no-print mb-6 flex flex-wrap items-center gap-3">
                <Button onClick={() => window.print()}>
                    <Printer className="size-5" aria-hidden />
                    {t('report.print')}
                </Button>
                <Button look="plain" onClick={() => window.history.back()}>
                    {t('auth.back')}
                </Button>
            </div>
            <header className="mb-6 flex flex-wrap items-start justify-between gap-4 border-b-2 border-ink pb-4">
                <Brand ground="light" />
                <p className="text-sm">
                    {t('report.for', { company })}
                    <br />
                    {time(analysis.at)}
                </p>
            </header>
            <h1 className="mb-4 text-xl">{tender.title}</h1>
            <Facts
                rows={[
                    ['Tender ID', tender.external_id],
                    [t('fact.office'), tender.office],
                    [t('fact.method'), tender.method && label('method', tender.method)],
                    [t('date.closes_at'), time(tender.closes_at)],
                    [t('fact.estimate'), <Estimate key="estimate" row={tender} />],
                    [t('fact.security'), tender.security_amount ? money(tender.security_amount) : t('common.not_stated')],
                    [t('analysis.type'), analysis.document_type],
                    [t('tender.official'), tender.official_url],
                ]}
            />
            <h2 className="mt-8 mb-2 text-lg">{t('analysis.result')}</h2>
            {analysis.verdict && (
                <>
                    <VerdictTag verdict={analysis.verdict} />
                    <p className="mt-2">{label('verdict_note', analysis.verdict)}</p>
                </>
            )}
            <ul className="mt-2 divide-y divide-line [&>li]:break-inside-avoid">
                {analysis.result?.checks.map((check) => (
                    <ResultLine key={check.key} check={check} />
                ))}
            </ul>
            <Disclaimer />
        </main>
    );
}
