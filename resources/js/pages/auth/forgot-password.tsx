import { Head, Link } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Notice, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

export default function ForgotPassword({ status }: { status: string | null }) {
    const { t } = useText();

    return (
        <>
            <Head title={t('auth.forgot')} />
            <Title note={t('auth.forgot_note')}>{t('auth.forgot')}</Title>
            {status && (
                <Notice tone="good" className="mb-5">
                    {status}
                </Notice>
            )}
            <Form
                action="/forgot-password"
                submit={t('auth.send_link')}
                fields={[{ name: 'email', label: t('auth.email'), type: 'email', autoComplete: 'username' }]}
            />
            <p className="mt-6">
                <Link className="link" href={to('/login')}>
                    {t('auth.back')}
                </Link>
            </p>
        </>
    );
}
