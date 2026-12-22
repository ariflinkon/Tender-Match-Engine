import { Head } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Notice, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';

export default function Invitation({
    company,
    email,
    token,
    matches,
}: {
    company: string;
    email: string;
    token: string;
    matches: boolean;
}) {
    const { t } = useText();

    return (
        <>
            <Head title={t('invite.title')} />
            <Title note={t('invite.note', { company })}>{t('invite.title')}</Title>
            {matches ? (
                <Form action={`/invitations/${token}`} submit={t('invite.accept')} fields={[]} />
            ) : (
                <Notice tone="gap">{t('invite.other_email', { email })}</Notice>
            )}
        </>
    );
}
