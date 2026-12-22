import { Head, usePage } from '@inertiajs/react';
import { ButtonAnchor, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

export default function SignInProblem({ message }: { message: string }) {
    const { t } = useText();
    const { supportEmail } = usePage<Shared>().props;

    return (
        <>
            <Head title={t('sign_in.problem')} />
            <Title note={message}>{t('sign_in.problem')}</Title>
            <div className="flex flex-wrap gap-3">
                <ButtonAnchor href={to('/login')}>{t('sign_in.again')}</ButtonAnchor>
                <ButtonAnchor look="plain" href={`mailto:${supportEmail}`}>
                    {t('sign_in.support')}
                </ButtonAnchor>
            </div>
        </>
    );
}
