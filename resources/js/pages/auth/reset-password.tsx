import { Head } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Title } from '@/components/ui';
import { useText } from '@/lib/i18n';

export default function ResetPassword({ email, token }: { email: string; token: string }) {
    const { t } = useText();

    return (
        <>
            <Head title={t('auth.new_password')} />
            <Title>{t('auth.new_password')}</Title>
            <Form
                action="/reset-password"
                values={{ email, token }}
                fields={[
                    { name: 'email', label: t('auth.email'), type: 'email', autoComplete: 'username' },
                    {
                        name: 'password',
                        label: t('auth.new_password'),
                        type: 'password',
                        autoComplete: 'new-password',
                        hint: t('auth.password_hint'),
                    },
                    { name: 'password_confirmation', label: t('auth.password_again'), type: 'password', autoComplete: 'new-password' },
                ]}
            />
        </>
    );
}
