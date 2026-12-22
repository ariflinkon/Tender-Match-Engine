import { Head, Link, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { Button, Pages, Section, Table, Tag, Title } from '@/components/ui';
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
}

export default function Customers({ q, rows }: Props) {
    const { t, num, date } = useText();
    const [text, setText] = useState(q);
    const search = (event: FormEvent) => {
        event.preventDefault();
        router.get(to('/admin/customers'), text ? { q: text } : {});
    };

    return (
        <>
            <Head title={t('admin.customers')} />
            <Title note={t('admin.customers_note')}>{t('admin.customers')}</Title>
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
        </>
    );
}
