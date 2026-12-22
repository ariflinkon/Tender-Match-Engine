import { Facts, Tag } from '@/components/ui';
import { useText } from '@/lib/i18n';

export interface Health {
    source: string;
    circuit: string;
    reason: string | null;
    changed_at: string | null;
    last_success_at: string | null;
    requests_today: number;
    daily_cap: number;
    pages_last_day: number;
    pages_last_hour: number;
    parse_failure_rate: number;
    newest_tender_at: string | null;
    robots: string;
    last_run: {
        kind: string;
        status: string;
        pages: number;
        found: number;
        failed: number;
        note: string | null;
        created_at: string;
    } | null;
}

export function CollectorHealth({ health }: { health: Health }) {
    const { t, num, label, time } = useText();

    return (
        <Facts
            rows={[
                [
                    t('admin.state'),
                    <Tag key="state" tone={health.circuit === 'running' ? 'good' : 'stop'}>
                        {label('circuit', health.circuit)}
                    </Tag>,
                ],
                [t('admin.reason'), health.reason && `${health.reason}${health.changed_at ? ` · ${time(health.changed_at)}` : ''}`],
                [t('admin.last_success'), health.last_success_at ? time(health.last_success_at) : t('data.never')],
                [t('admin.requests'), num(`${health.requests_today} / ${health.daily_cap}`)],
                [t('admin.pages'), t('admin.pages_value', { hour: health.pages_last_hour, day: health.pages_last_day })],
                [t('admin.failures'), num(`${health.parse_failure_rate}%`)],
                [
                    t('admin.newest'),
                    health.newest_tender_at &&
                        time(
                            health.newest_tender_at.includes('T')
                                ? health.newest_tender_at
                                : `${health.newest_tender_at.replace(' ', 'T')}Z`,
                        ),
                ],
                ['robots.txt', label('robots', health.robots)],
            ]}
        />
    );
}
