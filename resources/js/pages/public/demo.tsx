import { Head } from '@inertiajs/react';
import { Disclaimer, VerdictTag } from '@/components/tender';
import { ButtonLink, Facts, Notice, Section, Title } from '@/components/ui';
import { type ResultCheck, ResultLine } from '@/components/result';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

/** Made-up figures, labelled as an example, drawn with the same components as a real result. */
const CHECKS: ResultCheck[] = [
    {
        key: 'experience_years',
        clause: 'ITT 13.1(a)',
        need: '5',
        have: '8',
        short: null,
        status: 'pass',
        confirmed: true,
        source: 'tender_document',
        fix: null,
    },
    {
        key: 'similar_contract',
        clause: 'ITT 13.1(b)',
        need: '15000000',
        have: '17500000',
        short: null,
        status: 'pass',
        confirmed: true,
        source: 'tender_document',
        fix: null,
    },
    {
        key: 'turnover',
        clause: 'ITT 14.1(b)',
        need: '20000000',
        have: '26000000',
        short: null,
        status: 'pass',
        confirmed: true,
        source: 'tender_document',
        fix: null,
    },
    {
        key: 'liquid_assets',
        clause: 'ITT 14.1(c)',
        need: '6500000',
        have: '4000000',
        short: '2500000',
        status: 'fail',
        confirmed: true,
        source: 'tender_document',
        fix: 'credit_line',
    },
    {
        key: 'personnel',
        clause: 'ITT 15.1',
        need: null,
        have: null,
        short: null,
        status: 'pass',
        confirmed: true,
        source: 'tender_document',
        fix: null,
    },
];

export default function Demo() {
    const { t, label, money } = useText();

    return (
        <div className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
            <Head title={t('demo.title')} />
            <Notice tone="gap" className="mb-6 text-lg font-semibold">
                {t('demo.label')}
            </Notice>
            <Title>{t('demo.tender')}</Title>
            <Section title={t('analysis.result')}>
                <div className="sheet p-4 sm:p-6">
                    <VerdictTag verdict="FIXABLE" />
                    <p className="mt-3 text-lg">{label('verdict_note', 'FIXABLE')}</p>
                    <ul className="mt-3 divide-y divide-line">
                        {CHECKS.map((check) => (
                            <ResultLine key={check.key} check={check} />
                        ))}
                    </ul>
                    <Disclaimer />
                </div>
            </Section>
            <Section title={t('tender.facts')}>
                <Facts
                    rows={[
                        [t('fact.method'), label('method', 'OTM')],
                        [t('fact.estimate'), money('25000000')],
                        [t('fact.security'), money('500000')],
                        [t('fact.duration'), t('common.months', { n: 9 })],
                    ]}
                />
            </Section>
            <ButtonLink href={to('/register')}>{t('demo.start')}</ButtonLink>
        </div>
    );
}
