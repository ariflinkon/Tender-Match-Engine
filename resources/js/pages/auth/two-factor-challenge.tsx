import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Form } from '@/components/form';
import { Button, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';

export default function TwoFactorChallenge() {
    const { t } = useText();
    const [recovery, setRecovery] = useState(false);

    return (
        <>
            <Head title={t('auth.two_factor')} />
            <Title note={t(recovery ? 'auth.recovery_note' : 'auth.two_factor_note')}>{t('auth.two_factor')}</Title>
            <Form
                key={String(recovery)}
                action="/two-factor-challenge"
                submit={t('auth.login')}
                fields={
                    recovery
                        ? [{ name: 'recovery_code', label: t('auth.recovery_code'), autoComplete: 'one-time-code' }]
                        : [{ name: 'code', label: t('auth.code'), inputMode: 'numeric', autoComplete: 'one-time-code' }]
                }
            />
            <Button look="quiet" className="mt-4 -ml-4" onClick={() => setRecovery(!recovery)}>
                {t(recovery ? 'auth.use_code' : 'auth.use_recovery')}
            </Button>
        </>
    );
}
