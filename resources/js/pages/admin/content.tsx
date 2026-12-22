import { Head, router } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Button, Section, Table, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

interface Props {
    announcements: { id: number; title: string; body: string; starts_at: string; ends_at: string | null }[];
    pages: { slug: string; title: string; body: string }[];
}

export default function Content({ announcements, pages }: Props) {
    const { t, date } = useText();

    return (
        <>
            <Head title={t('admin.content')} />
            <Title>{t('admin.content')}</Title>
            <Section title={t('admin.announcements')}>
                <Table
                    empty={t('common.none')}
                    head={[t('tender.title'), t('admin.text'), t('billing.ends'), '']}
                    rows={announcements.map((item) => [
                        item.title,
                        item.body,
                        item.ends_at && date(item.ends_at),
                        (!item.ends_at || new Date(item.ends_at) > new Date()) && (
                            <Button
                                key="end"
                                look="quiet"
                                onClick={() => router.delete(to(`/admin/content/announcements/${item.id}`), { preserveScroll: true })}
                            >
                                {t('admin.end')}
                            </Button>
                        ),
                    ])}
                />
                <div className="sheet mt-4 max-w-xl p-5">
                    <Form
                        reset
                        action="/admin/content/announcements"
                        submit={t('admin.announce')}
                        fields={[
                            { name: 'title', label: t('tender.title') },
                            { name: 'body', label: t('admin.text'), type: 'textarea' },
                            { name: 'ends_at', label: t('billing.ends'), type: 'date', optional: true },
                        ]}
                    />
                </div>
            </Section>
            <Section title={t('admin.public_pages')} note={t('admin.public_pages_note')}>
                <div className="sheet divide-y divide-line">
                    {pages.map((page) => (
                        <details key={page.slug}>
                            <summary className="min-h-12 cursor-pointer px-4 py-3">
                                <strong className="font-semibold">{page.title}</strong> <span className="text-soft">{page.slug}</span>
                            </summary>
                            <div className="px-4 pb-5">
                                <Form
                                    action={`/admin/content/pages/${page.slug}`}
                                    method="put"
                                    values={{ title: page.title, body: page.body }}
                                    fields={[
                                        { name: 'title', label: t('tender.title') },
                                        { name: 'body', label: t('admin.text'), type: 'textarea', rows: 16 },
                                    ]}
                                />
                            </div>
                        </details>
                    ))}
                </div>
            </Section>
        </>
    );
}
