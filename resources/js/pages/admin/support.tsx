import { Head } from '@inertiajs/react';
import { Notice, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';

export default function Support({ company, until, data }: { company: string; until: string; data: Record<string, unknown> }) {
    const { t, time } = useText();

    return (
        <>
            <Head title={company} />
            <Title>{company}</Title>
            <Notice tone="gap" className="mb-6">
                {t('admin.support_view', { at: time(until) })}
            </Notice>
            {Object.entries(data).map(([key, value]) => (
                <details key={key} className="sheet mb-2">
                    <summary className="min-h-11 cursor-pointer px-4 py-2.5 font-mono">{key}</summary>
                    <pre tabIndex={0} className="overflow-x-auto px-4 pb-4 text-sm">
                        {JSON.stringify(value, null, 2)}
                    </pre>
                </details>
            ))}
        </>
    );
}
