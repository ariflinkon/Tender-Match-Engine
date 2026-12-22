import { Head, Link } from '@inertiajs/react';
import { VerdictTag } from '@/components/tender';
import { ButtonLink, Pages, Table, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Page, Verdict } from '@/types';

export default function Matches({
    rows,
    all,
}: {
    rows: Page<{ id: number; score: number; verdict: Verdict; report_note: string | null; company: string; tender: string }>;
    all: boolean;
}) {
    const { t, num } = useText();

    return (
        <>
            <Head title={t('admin.matches')} />
            <Title
                actions={
                    <ButtonLink look="plain" href={to(`/admin/matches${all ? '' : '?all=1'}`)}>
                        {t(all ? 'admin.only_reported' : 'admin.show_all')}
                    </ButtonLink>
                }
            >
                {t('admin.matches')}
            </Title>
            <Table
                empty={t('admin.no_reports')}
                head={[t('admin.company'), t('tender.title'), t('tender.match'), t('tender.verdict'), t('admin.note')]}
                rows={rows.data.map((row) => [
                    row.company,
                    <Link key="tender" className="link" href={to(`/admin/matches/${row.id}`)}>
                        {row.tender}
                    </Link>,
                    num(row.score),
                    <VerdictTag key="verdict" verdict={row.verdict} />,
                    row.report_note,
                ])}
            />
            <Pages page={rows} />
        </>
    );
}
