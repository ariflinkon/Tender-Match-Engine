import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, ButtonLink, Empty, Pages, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Page, Shared } from '@/types';

interface Alert {
    id: number;
    type: string;
    title: string;
    body: string;
    url: string | null;
    read: boolean;
    at: string;
}

export default function Alerts({ alerts }: { alerts: Page<Alert> }) {
    const { t, ago } = useText();
    const { unread } = usePage<Shared>().props;

    return (
        <>
            <Head title={t('nav.alerts')} />
            <Title
                actions={
                    <>
                        {unread > 0 && (
                            <Button look="plain" onClick={() => router.post(to('/alerts/read'), {}, { preserveScroll: true })}>
                                {t('alerts.read_all')}
                            </Button>
                        )}
                        <ButtonLink look="plain" href={to('/settings/alerts')}>
                            {t('alerts.settings')}
                        </ButtonLink>
                    </>
                }
            >
                {t('nav.alerts')}
            </Title>
            {alerts.data.length === 0 ? (
                <Empty title={t('alerts.none')}>{t('alerts.none_note')}</Empty>
            ) : (
                <ul className="sheet divide-y divide-line">
                    {alerts.data.map((alert) => (
                        <li key={alert.id} className={`px-4 py-3.5 ${alert.read ? '' : 'border-l-4 border-l-gecko'}`}>
                            <h2 className="text-base wrap-anywhere">
                                {!alert.read && <span className="sr-only">{t('alerts.new')}: </span>}
                                {alert.url ? (
                                    <Link href={alert.url} className="hover:underline">
                                        {alert.title}
                                    </Link>
                                ) : (
                                    alert.title
                                )}
                            </h2>
                            <p className="mt-0.5 wrap-anywhere whitespace-pre-line text-soft">{alert.body}</p>
                            <p className="mt-1 text-sm text-soft">{ago(alert.at)}</p>
                        </li>
                    ))}
                </ul>
            )}
            <Pages page={alerts} />
        </>
    );
}
