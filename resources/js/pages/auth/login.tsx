import { Head, Link } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Notice, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

export default function Login({ status }: { status: string | null }) {
    const { t } = useText();

    return (
        <>
            <Head title={t('auth.login')} />
            <Title>{t('auth.login')}</Title>
            {status && (
                <Notice tone="good" className="mb-5">
                    {status}
                </Notice>
            )}
            <Form
                action="/login"
                submit={t('auth.login')}
                fields={[
                    { name: 'email', label: t('auth.email'), type: 'email', autoComplete: 'username' },
                    { name: 'password', label: t('auth.password'), type: 'password', autoComplete: 'current-password' },
                    { name: 'remember', label: t('auth.remember'), type: 'check' },
                ]}
            />
            <p className="mt-6 flex flex-wrap gap-x-6 gap-y-2">
                <Link className="link" href={to('/register')}>
                    {t('auth.new_here')}
                </Link>
                <Link className="link" href={to('/forgot-password')}>
                    {t('auth.forgot')}
                </Link>
            </p>
        </>
    );
}
