import { Head, Link, router, useHttp, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Form } from '@/components/form';
import { Button, ButtonAnchor, ButtonLink, Dialog, Notice, Section, Tag, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

interface Props {
    twoFactor: { on: boolean; started: boolean };
    devices: { agent: string; ip: string | null; current: boolean; at: string }[];
    canExport: boolean;
}

export default function Account({ twoFactor, devices, canExport }: Props) {
    const { t, ago } = useText();
    const { auth, company, digits, locale } = usePage<Shared>().props;
    const [dialog, setDialog] = useState<'sessions' | 'delete' | null>(null);
    const [email, setEmail] = useState(false);
    const user = auth.user!;
    const languages = [
        { value: 'bn', label: 'বাংলা' },
        { value: 'en', label: 'English' },
    ];
    const current = {
        name: 'current_password',
        label: t('account.current_password'),
        type: 'password' as const,
        autoComplete: 'current-password',
    };

    return (
        <>
            <Head title={t('nav.settings')} />
            <Title
                actions={
                    <>
                        <ButtonLink look="plain" href={to('/settings/alerts')}>
                            {t('alerts.settings')}
                        </ButtonLink>
                        <ButtonLink look="plain" href={to('/companies/new')}>
                            {t('account.add_company')}
                        </ButtonLink>
                    </>
                }
            >
                {t('nav.settings')}
            </Title>
            <Section title={t('account.details')}>
                <div className="sheet p-4 sm:p-6">
                    <Form
                        columns
                        action="/settings/account"
                        method="patch"
                        values={{ name: user.name, email: user.email, locale, digits }}
                        fields={[
                            { name: 'name', label: t('auth.name'), autoComplete: 'name' },
                            { name: 'email', label: t('auth.email'), type: 'email', autoComplete: 'email', hint: t('account.email_note') },
                            { name: 'locale', label: t('account.language'), type: 'select', options: languages },
                            {
                                name: 'digits',
                                label: t('account.digits'),
                                type: 'select',
                                options: [
                                    { value: 'bn', label: '১২৩' },
                                    { value: 'en', label: '123' },
                                ],
                            },
                            { ...current, when: (data) => String(data.email).toLowerCase() !== user.email },
                        ]}
                    />
                </div>
            </Section>
            <Section title={t('account.password')}>
                <div className="sheet p-4 sm:p-6">
                    <Form
                        reset
                        columns
                        action="/settings/password"
                        method="put"
                        fields={[
                            current,
                            {
                                name: 'password',
                                label: t('auth.new_password'),
                                type: 'password',
                                autoComplete: 'new-password',
                                hint: t('auth.password_hint'),
                            },
                            {
                                name: 'password_confirmation',
                                label: t('auth.password_again'),
                                type: 'password',
                                autoComplete: 'new-password',
                            },
                        ]}
                    />
                </div>
            </Section>
            <Section title={t('auth.two_factor')} note={t('account.two_factor_note')}>
                <TwoFactor {...twoFactor} />
            </Section>
            <Section
                title={t('account.devices')}
                actions={
                    devices.length > 1 && (
                        <Button look="quiet" onClick={() => setDialog('sessions')}>
                            {t('account.sign_out_others')}
                        </Button>
                    )
                }
            >
                <ul className="sheet divide-y divide-line">
                    {devices.map((device, index) => (
                        <li key={index} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                            <span className="min-w-0 text-sm wrap-anywhere">
                                {device.agent || t('account.unknown_device')}
                                <span className="block text-soft">{device.ip}</span>
                            </span>
                            {device.current ? (
                                <Tag tone="good">{t('account.this_device')}</Tag>
                            ) : (
                                <span className="text-sm text-soft">{ago(device.at)}</span>
                            )}
                        </li>
                    ))}
                </ul>
            </Section>
            {company?.role === 'owner' && (
                <Section title={t('account.support')} note={t('account.support_note')}>
                    <div className="flex flex-wrap gap-2">
                        <Button look="plain" onClick={() => router.post(to('/support-consent'), { allow: true }, { preserveScroll: true })}>
                            {t('account.support_allow')}
                        </Button>
                        <Button
                            look="quiet"
                            onClick={() => router.post(to('/support-consent'), { allow: false }, { preserveScroll: true })}
                        >
                            {t('account.support_stop')}
                        </Button>
                    </div>
                </Section>
            )}
            <Section title={t('account.data')} note={t('account.data_note')}>
                <div className="flex flex-wrap items-center gap-3">
                    {canExport && (
                        <ButtonAnchor look="plain" href={to('/settings/export')}>
                            {t('account.export')}
                        </ButtonAnchor>
                    )}
                    <Button look="danger" onClick={() => setDialog('delete')}>
                        {t('account.delete')}
                    </Button>
                    <Link className="link" href={to('/page/privacy')}>
                        {t('page.privacy')}
                    </Link>
                </div>
            </Section>
            <Dialog title={t('account.sign_out_others')} open={dialog === 'sessions'} onClose={() => setDialog(null)}>
                <Form
                    action="/settings/sign-out-others"
                    submit={t('account.sign_out_others')}
                    fields={[current]}
                    onDone={() => setDialog(null)}
                />
            </Dialog>
            <Dialog title={t('account.delete')} open={dialog === 'delete'} onClose={() => setDialog(null)}>
                <p className="mb-4">{t('account.delete_note')}</p>
                <label className="mb-4 flex items-center gap-3">
                    <input
                        type="checkbox"
                        className="size-5 accent-teal"
                        checked={email}
                        onChange={(event) => setEmail(event.target.checked)}
                    />
                    {t('account.delete_sure')}
                </label>
                {email && <Form action="/settings/account" method="delete" look="danger" submit={t('account.delete')} fields={[current]} />}
            </Dialog>
        </>
    );
}

/** Fortify's own two-factor routes: turn on, scan, confirm with one code, keep the recovery codes. */
function TwoFactor({ on, started }: { on: boolean; started: boolean }) {
    const { t } = useText();
    const [qr, setQr] = useState<string | null>(null);
    const [codes, setCodes] = useState<string[]>([]);
    const http = useHttp<Record<string, never>, any>({});
    const path = '/user/two-factor-authentication';

    useEffect(() => {
        if (started && !on) {
            void http.get(to('/user/two-factor-qr-code'), { onSuccess: (data) => setQr(data.svg) });
        }
        // Runs when the state changes on the server, not on each render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [started, on]);

    if (!started) {
        return (
            <Button look="plain" onClick={() => router.post(to(path), {}, { preserveScroll: true })}>
                {t('account.two_factor_on')}
            </Button>
        );
    }

    return (
        <div className="sheet grid gap-4 p-4 sm:p-6">
            {on ? (
                <Notice tone="good">{t('account.two_factor_active')}</Notice>
            ) : (
                <>
                    <p>{t('account.two_factor_scan')}</p>
                    {qr && (
                        <img
                            alt={t('account.two_factor_qr')}
                            className="size-48 rounded bg-white p-2"
                            src={`data:image/svg+xml;utf8,${encodeURIComponent(qr)}`}
                        />
                    )}
                    <Form
                        action="/user/confirmed-two-factor-authentication"
                        submit={t('auth.confirm')}
                        fields={[{ name: 'code', label: t('auth.code'), inputMode: 'numeric', autoComplete: 'one-time-code' }]}
                    />
                </>
            )}
            {codes.length > 0 && (
                <div>
                    <p className="mb-2">{t('account.recovery_note')}</p>
                    <pre className="rounded bg-sunk p-3 font-mono text-sm">{codes.join('\n')}</pre>
                </div>
            )}
            <div className="flex flex-wrap gap-2">
                <Button
                    look="plain"
                    onClick={() => void http.get(to('/user/two-factor-recovery-codes'), { onSuccess: (data) => setCodes(data) })}
                >
                    {t('account.recovery_show')}
                </Button>
                <Button look="danger" onClick={() => router.delete(to(path), { preserveScroll: true })}>
                    {t('account.two_factor_off')}
                </Button>
            </div>
        </div>
    );
}
