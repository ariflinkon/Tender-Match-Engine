import { Head, usePage } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Notice, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import type { Shared } from '@/types';

export default function VerifyEmail({ status, mailReady }: { status: string | null; mailReady: boolean }) {
    const { t } = useText();
    const { auth, supportEmail } = usePage<Shared>().props;

    return (
        <>
            <Head title={t('auth.verify')} />
            <Title note={mailReady ? t('auth.verify_note', { email: auth.user?.email ?? '' }) : undefined}>{t('auth.verify')}</Title>
            {mailReady ? (
                <>
                    {status === 'verification-link-sent' && (
                        <Notice tone="good" className="mb-5">
                            {t('auth.verify_sent')}
                        </Notice>
                    )}
                    <Form action="/email/verification-notification" submit={t('auth.verify_again')} fields={[]} />
                    <p className="mt-6 text-soft">{t('auth.verify_help', { email: supportEmail })}</p>
                </>
            ) : (
                <Notice>{t('auth.verify_manual', { email: supportEmail })}</Notice>
            )}
        </>
    );
}
