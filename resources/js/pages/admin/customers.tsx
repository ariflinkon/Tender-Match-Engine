import { Head, Link, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { Form } from '@/components/form';
import { Button, Dialog, Pages, Section, Table, Tag, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Page } from '@/types';

interface Props {
    q: string;
    rows: Page<{
        id: number;
        name: string;
        users_count: number;
        plan: string | null;
        trial: boolean | null;
        ends_at: string | null;
        suspended: boolean;
    }>;
    unverified: { id: number; name: string; email: string; created_at: string }[];
}

export default function Customers({ q, rows, unverified }: Props) {
    const { t, num, date } = useText();
    const [text, setText] = useState(q);
    const [verify, setVerify] = useState<Props['unverified'][number] | null>(null);
    const search = (event: FormEvent) => {
        event.preventDefault();
        router.get(to('/admin/customers'), text ? { q: text } : {});
    };

    return (
        <>
            <Head title={t('admin.customers')} />
            <Title>{t('admin.customers')}</Title>
            <form onSubmit={search} role="search" className="mb-5 flex max-w-xl gap-2">
                <input
                    className="field"
                    type="search"
                    aria-label={t('admin.search_customers')}
                    placeholder={t('admin.search_customers')}
                    value={text}
                    onChange={(event) => setText(event.target.value)}
                />
                <Button type="submit">{t('filter.find')}</Button>
            </form>
            <Section title={t('admin.companies')}>
                <Table
                    empty={t('common.none')}
                    head={[t('admin.company'), t('admin.user'), t('billing.plan'), t('billing.ends'), t('admin.state')]}
                    rows={rows.data.map((row) => [
                        <Link key="name" className="link" href={to(`/admin/customers/${row.id}`)}>
                            {row.name}
                        </Link>,
                        num(row.users_count),
                        row.plan && `${row.plan}${row.trial ? ` (${t('admin.trial')})` : ''}`,
                        row.ends_at && date(row.ends_at),
                        row.suspended && (
                            <Tag key="state" tone="stop">
                                {t('admin.suspended')}
                            </Tag>
                        ),
                    ])}
                />
                <Pages page={rows} />
            </Section>
            {unverified.length > 0 && (
                <Section title={t('admin.unverified')} note={t('admin.unverified_note')}>
                    <Table
                        head={[t('auth.name'), t('auth.email'), t('admin.at'), '']}
                        rows={unverified.map((user) => [
                            user.name,
                            user.email,
                            date(user.created_at),
                            <Button key="verify" look="quiet" onClick={() => setVerify(user)}>
                                {t('admin.verify')}
                            </Button>,
                        ])}
                    />
                </Section>
            )}
            <Dialog title={t('admin.verify')} open={verify !== null} onClose={() => setVerify(null)}>
                <p className="mb-4 break-all">{verify?.email}</p>
                <Form
                    action={`/admin/users/${verify?.id}/verify`}
                    submit={t('admin.verify')}
                    fields={[{ name: 'reason', label: t('admin.reason') }]}
                    onDone={() => setVerify(null)}
                />
            </Dialog>
        </>
    );
}
