import { Head, Link, router } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Button, Section, Table, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

interface Props {
    failures: { id: number; kind: string; ref: string; reason: string; created_at: string }[];
    uncertain: {
        id: number;
        external_id: string;
        title: string;
        package_no: string | null;
        security_amount: string | null;
        estimate: { amount: string | null; listed_cost: string | null; confidence: string };
        package: { package_no: string; description: string } | null;
    }[];
    unclassified: { id: number; external_id: string; title: string }[];
    estimates: Record<string, number>;
}

export default function Quality({ failures, uncertain, unclassified, estimates }: Props) {
    const { t, num, label, money, time } = useText();

    return (
        <>
            <Head title={t('admin.quality')} />
            <Title>{t('admin.quality')}</Title>
            <Section title={t('admin.estimates')}>
                <Table
                    empty={t('common.none')}
                    head={[t('admin.kind'), t('admin.count')]}
                    rows={Object.entries(estimates).map(([key, total]) => [label('confidence', key), num(total)])}
                />
            </Section>
            <Section title={t('admin.parse_failures')} note={t('admin.parse_failures_note')}>
                <Table
                    empty={t('common.none')}
                    head={[t('admin.at'), t('admin.kind'), t('admin.ref'), t('admin.reason'), '']}
                    rows={failures.map((item) => [
                        time(item.created_at),
                        item.kind,
                        item.ref,
                        item.reason,
                        <span key="actions" className="flex">
                            <Button
                                look="quiet"
                                onClick={() => router.post(to(`/admin/quality/failures/${item.id}/retry`), {}, { preserveScroll: true })}
                            >
                                {t('admin.retry')}
                            </Button>
                            <Button
                                look="quiet"
                                onClick={() => router.delete(to(`/admin/quality/failures/${item.id}`), { preserveScroll: true })}
                            >
                                {t('admin.dismiss')}
                            </Button>
                        </span>,
                    ])}
                />
            </Section>
            <Section title={t('admin.uncertain')}>
                <Table
                    empty={t('common.none')}
                    head={['ID', t('tender.title'), t('fact.estimate'), t('admin.listed'), t('fact.security'), t('admin.matched_with')]}
                    rows={uncertain.map((item) => [
                        item.external_id,
                        `${item.title}${item.package_no ? ` (${item.package_no})` : ''}`,
                        `${item.estimate.amount ? money(item.estimate.amount) : ''} ${label('confidence', item.estimate.confidence)}`,
                        item.estimate.listed_cost,
                        item.security_amount && money(item.security_amount),
                        item.package && `${item.package.package_no}: ${item.package.description}`,
                    ])}
                />
            </Section>
            <Section
                title={t('admin.unclassified')}
                note={
                    <Link className="link" href={to('/admin/rules')}>
                        {t('admin.add_phrase')}
                    </Link>
                }
            >
                <Table
                    empty={t('common.none')}
                    head={['ID', t('tender.title')]}
                    rows={unclassified.map((item) => [item.external_id, item.title])}
                />
            </Section>
            <Section title={t('admin.import')} note={t('admin.import_note')}>
                <div className="sheet max-w-xl p-5">
                    <Form
                        reset
                        action="/admin/quality/import"
                        submit={t('admin.import')}
                        fields={[{ name: 'file', label: t('admin.import_file'), type: 'file' }]}
                    />
                </div>
            </Section>
        </>
    );
}
