import { Head, Link } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

export default function Register() {
    const { t } = useText();

    return (
        <>
            <Head title={t('auth.register')} />
            <Title note={t('auth.register_note')}>{t('auth.register')}</Title>
            <Form
                action="/register"
                submit={t('auth.register')}
                fields={[
                    { name: 'name', label: t('auth.name'), autoComplete: 'name' },
                    { name: 'email', label: t('auth.email'), type: 'email', autoComplete: 'username' },
                    { name: 'phone', label: t('auth.phone'), type: 'tel', autoComplete: 'tel', hint: t('auth.phone_hint') },
                    {
                        name: 'password',
                        label: t('auth.password'),
                        type: 'password',
                        autoComplete: 'new-password',
                        hint: t('auth.password_hint'),
                    },
                    { name: 'password_confirmation', label: t('auth.password_again'), type: 'password', autoComplete: 'new-password' },
                ]}
            >
                <p className="text-sm text-soft">
                    {t('auth.agree')}{' '}
                    <Link className="link" href={to('/page/terms')}>
                        {t('page.terms')}
                    </Link>
                    ,{' '}
                    <Link className="link" href={to('/page/privacy')}>
                        {t('page.privacy')}
                    </Link>
                </p>
            </Form>
            <p className="mt-6">
                <Link className="link" href={to('/login')}>
                    {t('auth.have_account')}
                </Link>
            </p>
        </>
    );
}
