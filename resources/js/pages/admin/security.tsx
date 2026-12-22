import { Head, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { Form } from '@/components/form';
import { Button, Dialog, Pages, Section, Table, Tag, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Page } from '@/types';

interface Props {
    admins: { id: number; name: string; email: string; admin_role: string; two_factor_confirmed_at: string | null }[];
    log: Page<{
        id: number;
        user_id: number | null;
        company_id: number | null;
        event: string;
        data: unknown;
        ip: string | null;
        created_at: string;
    }>;
    event: string;
}

const ROLES = ['super_admin', 'support', 'data_editor', 'finance'];

export default function Security({ admins, log, event }: Props) {
    const { t, label, time } = useText();
    const [text, setText] = useState(event);
    const [editing, setEditing] = useState<Props['admins'][number] | null>(null);
    const search = (submit: FormEvent) => {
        submit.preventDefault();
        router.get(to('/admin/security'), text ? { event: text } : {});
    };

    return (
        <>
            <Head title={t('admin.security')} />
            <Title>{t('admin.security')}</Title>
            <Section title={t('admin.staff')} note={t('admin.staff_note')}>
                <Table
                    head={[t('auth.name'), t('auth.email'), t('team.role'), t('auth.two_factor'), '']}
                    rows={admins.map((admin) => [
                        admin.name,
                        admin.email,
                        label('admin_role', admin.admin_role),
                        admin.two_factor_confirmed_at ? (
                            <Tag key="two" tone="good">
                                {t('common.yes')}
                            </Tag>
                        ) : (
                            <Tag key="two" tone="stop">
                                {t('common.no')}
                            </Tag>
                        ),
                        <Button key="edit" look="quiet" onClick={() => setEditing(admin)}>
                            {t('common.edit')}
                        </Button>,
                    ])}
                />
            </Section>
            <Section title={t('admin.log')}>
                <form onSubmit={search} className="mb-3 flex max-w-md gap-2">
                    <input
                        className="field"
                        aria-label={t('admin.event')}
                        placeholder={t('admin.event')}
                        value={text}
                        onChange={(change) => setText(change.target.value)}
                    />
                    <Button type="submit" look="plain">
                        {t('filter.find')}
                    </Button>
                </form>
                <Table
                    empty={t('common.none')}
                    head={[t('admin.at'), t('admin.event'), t('admin.user'), t('admin.company'), 'IP', t('admin.note')]}
                    rows={log.data.map((row) => [
                        time(row.created_at),
                        <code key="event">{row.event}</code>,
                        row.user_id,
                        row.company_id,
                        row.ip,
                        <code key="data" className="text-sm break-all">
                            {row.data ? JSON.stringify(row.data) : ''}
                        </code>,
                    ])}
                />
                <Pages page={log} />
            </Section>
            <Dialog title={editing?.name ?? ''} open={editing !== null} onClose={() => setEditing(null)}>
                {editing && (
                    <Form
                        action={`/admin/users/${editing.id}/role`}
                        values={{ admin_role: editing.admin_role }}
                        fields={[
                            {
                                name: 'admin_role',
                                label: t('team.role'),
                                type: 'select',
                                optional: true,
                                options: ROLES.map((value) => ({ value, label: label('admin_role', value) })),
                                hint: t('admin.role_empty'),
                            },
                            { name: 'reason', label: t('admin.reason') },
                        ]}
                        onDone={() => setEditing(null)}
                    />
                )}
            </Dialog>
        </>
    );
}
