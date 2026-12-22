import { Head } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Title } from '@/components/ui';
import { useText } from '@/lib/i18n';

export default function ConfirmPassword() {
    const { t } = useText();

    return (
        <>
            <Head title={t('auth.confirm')} />
            <Title note={t('auth.confirm_note')}>{t('auth.confirm')}</Title>
            <Form
                action="/user/confirm-password"
                submit={t('auth.confirm')}
                fields={[{ name: 'password', label: t('auth.password'), type: 'password', autoComplete: 'current-password' }]}
            />
        </>
    );
}
