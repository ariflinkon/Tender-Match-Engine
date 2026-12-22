import { Head } from '@inertiajs/react';
import { CollectorHealth, type Health } from '@/components/health';
import { Section, Title } from '@/components/ui';
import { type Key, useText } from '@/lib/i18n';

export default function Overview({ stats, collector }: { stats: Record<string, number | string>; collector: Health }) {
    const { t, num, money } = useText();

    return (
        <>
            <Head title={t('admin.overview')} />
            <Title>{t('admin.overview')}</Title>
            <dl className="sheet mb-8 grid grid-cols-2 gap-px overflow-hidden bg-line lg:grid-cols-3">
                {Object.entries(stats).map(([key, value]) => (
                    <div key={key} className="bg-sheet px-4 py-3">
                        <dt className="text-soft">{t(`stat.${key}` as Key)}</dt>
                        <dd className="font-display text-2xl font-bold">{key === 'revenue_month' ? money(String(value)) : num(value)}</dd>
                    </div>
                ))}
            </dl>
            <Section title={t('admin.collector')}>
                <CollectorHealth health={collector} />
            </Section>
        </>
    );
}
