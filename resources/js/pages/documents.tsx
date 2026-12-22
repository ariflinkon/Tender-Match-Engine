import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { type Field, Form } from '@/components/form';
import { Button, ButtonAnchor, Dialog, Empty, Tag, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

interface Paper {
    id: number;
    type: string;
    label: string | null;
    original_name: string | null;
    issued_on: string | null;
    expires_on: string | null;
    link: string | null;
}

export default function Documents({ types, documents }: { types: string[]; documents: Paper[] }) {
    const { t, label, date } = useText();
    const { company } = usePage<Shared>().props;
    const [editing, setEditing] = useState<Paper | 'new' | null>(null);
    const locked = company?.readOnly;
    const fields: Field[] = [
        { name: 'label', label: t('documents.label'), optional: true },
        { name: 'issued_on', label: t('documents.issued'), type: 'date', optional: true },
        { name: 'expires_on', label: t('documents.expires'), type: 'date', optional: true, hint: t('documents.expires_why') },
        { name: 'file', label: t('documents.file'), type: 'file', optional: true, hint: t('documents.file_hint') },
    ];
    const state = (paper: Paper) => {
        if (!paper.expires_on) {
            return <Tag>{t('documents.no_date')}</Tag>;
        }
        const days = Math.floor((new Date(`${paper.expires_on}T23:59:59+06:00`).getTime() - Date.now()) / 86_400_000);

        return days < 0 ? (
            <Tag tone="stop">{t('documents.expired')}</Tag>
        ) : days <= 30 ? (
            <Tag tone="gap">{t('documents.soon', { n: days })}</Tag>
        ) : (
            <Tag tone="good">{t('documents.valid')}</Tag>
        );
    };

    return (
        <>
            <Head title={t('nav.documents')} />
            <Title note={t('documents.note')} actions={!locked && <Button onClick={() => setEditing('new')}>{t('documents.add')}</Button>}>
                {t('nav.documents')}
            </Title>
            {documents.length === 0 ? (
                <Empty title={t('documents.none')}>{t('documents.none_note')}</Empty>
            ) : (
                <ul className="sheet divide-y divide-line">
                    {documents.map((paper) => (
                        <li key={paper.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                            <div className="min-w-48 flex-1">
                                <p className="font-semibold">{paper.label || label('paper', paper.type)}</p>
                                <p className="text-sm text-soft">
                                    {[
                                        paper.label && label('paper', paper.type),
                                        paper.expires_on && t('documents.until', { date: date(paper.expires_on) }),
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            </div>
                            {state(paper)}
                            <span className="flex">
                                {paper.link && (
                                    <ButtonAnchor look="quiet" href={paper.link}>
                                        {t('documents.open')}
                                    </ButtonAnchor>
                                )}
                                {!locked && (
                                    <>
                                        <Button look="quiet" onClick={() => setEditing(paper)}>
                                            {t('common.edit')}
                                        </Button>
                                        <Button
                                            look="quiet"
                                            onClick={() => router.delete(to(`/documents/${paper.id}`), { preserveScroll: true })}
                                        >
                                            {t('common.remove')}
                                        </Button>
                                    </>
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            <Dialog
                title={editing === 'new' ? t('documents.add') : t('common.edit')}
                open={editing !== null}
                onClose={() => setEditing(null)}
            >
                {editing === 'new' ? (
                    <Form
                        action="/documents"
                        fields={[
                            {
                                name: 'type',
                                label: t('documents.type'),
                                type: 'select',
                                options: types.map((value) => ({ value, label: label('paper', value) })),
                            },
                            ...fields,
                        ]}
                        onDone={() => setEditing(null)}
                    />
                ) : (
                    editing && (
                        <Form
                            action={`/documents/${editing.id}`}
                            method="put"
                            values={{ label: editing.label, issued_on: editing.issued_on, expires_on: editing.expires_on }}
                            fields={fields}
                            onDone={() => setEditing(null)}
                        />
                    )
                )}
            </Dialog>
        </>
    );
}
