import { Head } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Title } from '@/components/ui';
import { useText } from '@/lib/i18n';

export default function AdminLogin() {
    const { t } = useText();

    return (
        <div className="mx-auto max-w-lg">
            <Head title={t('admin.login')} />
            <Title note={t('admin.login_note')}>{t('admin.login')}</Title>
            <Form
                action="/admin/login"
                submit={t('auth.login')}
                fields={[
                    { name: 'email', label: t('auth.email'), type: 'email', autoComplete: 'username' },
                    { name: 'password', label: t('auth.password'), type: 'password', autoComplete: 'current-password' },
                    { name: 'code', label: t('auth.code'), inputMode: 'numeric', autoComplete: 'one-time-code' },
                ]}
            />
        </div>
    );
}
