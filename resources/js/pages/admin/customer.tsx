import { Head, usePage } from '@inertiajs/react';
import { type ReactNode, useState } from 'react';
import { type Field, Form } from '@/components/form';
import { Button, ButtonLink, Dialog, Facts, Section, Table, Tag, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Access, Shared } from '@/types';

interface Props {
    company: { id: number; name: string; name_en: string | null; suspended: boolean; created_at: string; support_until: string | null };
    access: Access;
    completeness: number;
    users: { id: number; name: string; email: string; phone: string | null; role: string; verified: boolean; suspended: boolean }[];
    payments: {
        id: number;
        plan: { name: string };
        months: number;
        amount: string;
        status: string;
        gateway: string;
        gateway_transaction_id: string | null;
        created_at: string;
    }[];
    plans: { id: number; name: string }[];
    terms: number[];
    license: { status: string; last_error: string | null; synced_until: string | null } | null;
}
type Action = { title: string; action: string; fields: Field[]; danger?: boolean };

export default function Customer({ company, access, completeness, users, payments, plans, terms, license }: Props) {
    const { t, num, label, money, date, time } = useText();
    const { admin } = usePage<Shared>().props;
    const [dialog, setDialog] = useState<Action | null>(null);
    const reason: Field = { name: 'reason', label: t('admin.reason') };
    const can = (role: string) => ['super_admin', role].includes(admin?.admin_role ?? '');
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
                        {can('support') &&
                            ask({
                                title: t('admin.extend'),
                                action: `/admin/customers/${company.id}/extend`,
                                fields: [{ name: 'days', label: t('admin.days'), type: 'number' }, reason],
                            })}
                        {can('finance') &&
                            ask({
                                title: t('admin.record_payment'),
                                action: `/admin/customers/${company.id}/payments`,
                                fields: [
                                    {
                                        name: 'plan',
                                        label: t('billing.plan'),
                                        type: 'select',
                                        options: plans.map((plan) => ({ value: String(plan.id), label: plan.name })),
                                    },
                                    {
                                        name: 'months',
                                        label: t('billing.term'),
                                        type: 'select',
                                        options: terms.map((term) => ({ value: String(term), label: t('common.months', { n: term }) })),
                                    },
                                    { name: 'reference', label: t('billing.reference') },
                                    reason,
                                ],
                            })}
                        {can('support') &&
                            ask(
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
                        [t('admin.license'), license && `${license.status}${license.last_error ? `: ${license.last_error}` : ''}`],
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
                    head={[t('auth.name'), t('auth.email'), t('auth.phone'), t('team.role'), t('admin.state'), '']}
                    rows={users.map((user) => [
                        user.name,
                        user.email,
                        user.phone,
                        label('role', user.role),
                        <span key="state" className="flex flex-wrap gap-1">
                            {!user.verified && <Tag tone="gap">{t('admin.not_verified')}</Tag>}
                            {user.suspended && <Tag tone="stop">{t('admin.suspended')}</Tag>}
                        </span>,
                        can('support') && (
                            <span key="actions" className="flex">
                                {!user.verified &&
                                    ask({ title: t('admin.verify'), action: `/admin/users/${user.id}/verify`, fields: [reason] }, 'quiet')}
                                {ask(
                                    {
                                        title: t(user.suspended ? 'admin.unsuspend' : 'admin.suspend'),
                                        action: `/admin/users/${user.id}/suspend`,
                                        fields: [reason],
                                    },
                                    'quiet',
                                )}
                            </span>
                        ),
                    ])}
                />
            </Section>
            <Section title={t('billing.history')}>
                <Table
                    empty={t('billing.no_history')}
                    head={[t('billing.date'), t('billing.plan'), t('billing.amount'), t('billing.state'), t('billing.reference'), '']}
                    rows={payments.map((payment) => [
                        date(payment.created_at),
                        `${payment.plan.name}, ${t('common.months', { n: payment.months })}`,
                        money(payment.amount),
                        label('payment', payment.status),
                        `${payment.gateway} ${payment.gateway_transaction_id ?? ''}`,
                        payment.status === 'paid' &&
                            can('finance') &&
                            ask(
                                {
                                    title: t('admin.refund'),
                                    action: `/admin/payments/${payment.id}/refund`,
                                    fields: [
                                        { ...reason, hint: t('admin.refund_note') },
                                        { name: 'end_access', label: t('admin.end_access'), type: 'check' },
                                    ],
                                    danger: true,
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
