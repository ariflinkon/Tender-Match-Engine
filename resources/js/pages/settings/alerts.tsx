import { Head, Link, router, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import { Button, ButtonAnchor, Notice, Section, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

interface Props {
    rules: Record<string, { frequency: string; channels: string[] }>;
    push: { key: string | null; devices: number };
    telegram: { ready: boolean; allowed: boolean; bot: string | null; linked: boolean; code: string | null };
}

const CHANNELS = ['email', 'push', 'telegram'];

/** The browser wants the public key as bytes. */
const keyBytes = (key: string) => Uint8Array.from(atob(key.replace(/-/g, '+').replace(/_/g, '/')), (letter) => letter.charCodeAt(0));

export default function AlertSettings({ rules, push, telegram }: Props) {
    const { t, label } = useText();
    const [state, setState] = useState<'idle' | 'on' | 'blocked' | 'failed'>('idle');
    const http = useHttp<Record<string, any>>({});
    const supported = typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window;

    const save = (type: string, rule: { frequency: string; channels: string[] }) =>
        router.put(to('/settings/alerts'), { type, ...rule }, { preserveScroll: true });

    async function turnOn() {
        if ((await Notification.requestPermission()) !== 'granted') {
            setState('blocked');

            return;
        }
        try {
            const registration = await navigator.serviceWorker.register(to('/sw.js'), { scope: to('/') });
            const subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: keyBytes(push.key ?? ''),
            });
            http.transform(() => subscription.toJSON() as Record<string, any>);
            await http.post(to('/settings/push'), {
                onSuccess: () => setState('on'),
                onError: () => setState('failed'),
                onHttpException: () => setState('failed'),
            });
        } catch (error) {
            console.error(error);
            setState('failed');
        }
    }

    return (
        <>
            <Head title={t('alerts.settings')} />
            <Title note={t('alerts.settings_note')}>{t('alerts.settings')}</Title>
            <Section title={t('alerts.what')}>
                <ul className="sheet divide-y divide-line">
                    {Object.entries(rules).map(([type, rule]) => (
                        <li key={type} className="grid gap-3 px-4 py-4 md:grid-cols-[1fr_11rem_auto] md:items-center">
                            <div>
                                <p className="font-semibold">{label('alert', type)}</p>
                                <p className="text-sm text-soft">{label('alert_note', type)}</p>
                            </div>
                            <select
                                className="field"
                                aria-label={t('alerts.when', { name: label('alert', type) })}
                                value={rule.frequency}
                                onChange={(event) => save(type, { ...rule, frequency: event.target.value })}
                            >
                                {['instant', 'daily', 'off'].map((value) => (
                                    <option key={value} value={value}>
                                        {label('frequency', value)}
                                    </option>
                                ))}
                            </select>
                            <div className="flex flex-wrap gap-x-4">
                                {CHANNELS.map((channel) => (
                                    <label key={channel} className="flex min-h-11 cursor-pointer items-center gap-2">
                                        <input
                                            type="checkbox"
                                            className="size-5 accent-teal"
                                            disabled={rule.frequency === 'off'}
                                            checked={rule.channels.includes(channel)}
                                            onChange={(event) =>
                                                save(type, {
                                                    ...rule,
                                                    channels: event.target.checked
                                                        ? [...rule.channels, channel]
                                                        : rule.channels.filter((item) => item !== channel),
                                                })
                                            }
                                        />
                                        {label('channel', channel)}
                                    </label>
                                ))}
                            </div>
                        </li>
                    ))}
                </ul>
            </Section>
            <Section title={t('alerts.push')} note={t('alerts.push_note', { n: push.devices })}>
                {!push.key || !supported ? (
                    <Notice>{t(push.key ? 'alerts.push_unsupported' : 'alerts.push_closed')}</Notice>
                ) : (
                    <>
                        <Button look="plain" onClick={() => void turnOn()} disabled={http.processing}>
                            {t('alerts.push_on')}
                        </Button>
                        {state !== 'idle' && (
                            <Notice tone={state === 'on' ? 'good' : 'gap'} className="mt-3">
                                {t(`alerts.push_${state}`)}
                            </Notice>
                        )}
                    </>
                )}
            </Section>
            <Section title="Telegram">
                {!telegram.ready ? (
                    <Notice>{t('alerts.telegram_closed')}</Notice>
                ) : !telegram.allowed ? (
                    <Notice>
                        {t('alerts.telegram_plan')}{' '}
                        <Link className="link" href={to('/billing')}>
                            {t('nav.billing')}
                        </Link>
                    </Notice>
                ) : telegram.linked ? (
                    <div className="flex flex-wrap items-center gap-4">
                        <p>{t('alerts.telegram_linked')}</p>
                        <Button look="plain" onClick={() => router.delete(to('/settings/telegram'), { preserveScroll: true })}>
                            {t('alerts.telegram_unlink')}
                        </Button>
                    </div>
                ) : telegram.code ? (
                    <div>
                        <p className="mb-3">{t('alerts.telegram_step')}</p>
                        <ButtonAnchor href={`https://t.me/${telegram.bot}?start=${telegram.code}`} target="_blank" rel="noreferrer">
                            {t('alerts.telegram_open')}
                        </ButtonAnchor>
                    </div>
                ) : (
                    <Button look="plain" onClick={() => router.post(to('/settings/telegram'), {}, { preserveScroll: true })}>
                        {t('alerts.telegram_link')}
                    </Button>
                )}
            </Section>
        </>
    );
}
