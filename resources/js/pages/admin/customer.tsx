import { Head } from '@inertiajs/react';
import { type ReactNode, useState } from 'react';
import { type Field, Form } from '@/components/form';
import { Button, ButtonAnchor, ButtonLink, Dialog, Facts, Section, Table, Tag, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Access } from '@/types';

interface Props {
    company: { id: number; name: string; name_en: string | null; suspended: boolean; created_at: string; support_until: string | null };
    access: Access;
    completeness: number;
    users: { id: number; name: string; email: string; phone: string | null; role: string; license: string | null; suspended: boolean }[];
    licenses: string;
}
type Action = { title: string; action: string; fields: Field[]; danger?: boolean };

export default function Customer({ company, access, completeness, users, licenses }: Props) {
    const { t, num, label, date, time } = useText();
    const [dialog, setDialog] = useState<Action | null>(null);
    const reason: Field = { name: 'reason', label: t('admin.reason') };
    const ask = (action: Action, look: 'plain' | 'quiet' | 'danger' = 'plain'): ReactNode => (
        <Button key={action.action} look={look} onClick={() => setDialog(action)}>
            {action.title}
        </Button>
    );

    return (
        <>
            <Head title={company.name} />
            <Title
                note={company.name_en}
                actions={
                    <>
                        <ButtonAnchor look="plain" href={licenses}>
                            {t('admin.main')}
                        </ButtonAnchor>
                        <ButtonLink look="plain" method="post" as="button" href={to(`/admin/customers/${company.id}/refresh`)}>
                            {t('admin.refresh')}
                        </ButtonLink>
                        {ask(
                            {
                                title: t(company.suspended ? 'admin.unsuspend' : 'admin.suspend'),
                                action: `/admin/customers/${company.id}/suspend`,
                                fields: [reason],
                                danger: !company.suspended,
                            },
                            'danger',
                        )}
                    </>
                }
            >
                {company.name}
            </Title>
            <Section title={t('admin.state')}>
                <Facts
                    rows={[
                        [t('billing.plan'), access.plan],
                        [t('billing.state'), label('access_state', access.state)],
                        [t('billing.ends'), access.ends_at && time(access.ends_at)],
                        [t('nav.profile'), num(`${completeness}%`)],
                        [t('admin.joined'), date(company.created_at)],
                        [t('admin.suspended'), company.suspended && t('common.yes')],
                        [
                            t('account.support'),
                            company.support_until ? (
                                <span className="flex flex-wrap items-center gap-3">
                                    {time(company.support_until)}
                                    <ButtonLink look="plain" href={to(`/admin/customers/${company.id}/support`)}>
                                        {t('admin.view_data')}
                                    </ButtonLink>
                                </span>
                            ) : (
                                t('admin.no_consent')
                            ),
                        ],
                    ]}
                />
            </Section>
            <Section title={t('admin.user')}>
                <Table
                    head={[t('auth.name'), t('auth.email'), t('auth.phone'), t('team.role'), t('admin.license'), t('admin.state'), '']}
                    rows={users.map((user) => [
                        user.name,
                        user.email,
                        user.phone,
                        label('role', user.role),
                        user.license,
                        user.suspended && (
                            <Tag key="state" tone="stop">
                                {t('admin.suspended')}
                            </Tag>
                        ),
                        ask(
                            {
                                title: t(user.suspended ? 'admin.unsuspend' : 'admin.suspend'),
                                action: `/admin/users/${user.id}/suspend`,
                                fields: [reason],
                            },
                            'quiet',
                        ),
                    ])}
                />
            </Section>
            <Dialog title={dialog?.title ?? ''} open={dialog !== null} onClose={() => setDialog(null)}>
                {dialog && (
                    <Form
                        action={dialog.action}
                        submit={dialog.title}
                        look={dialog.danger ? 'danger' : 'main'}
                        fields={dialog.fields}
                        onDone={() => setDialog(null)}
                    />
                )}
            </Dialog>
        </>
    );
}
