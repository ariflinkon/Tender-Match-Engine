import { Head } from '@inertiajs/react';
import { ButtonLink, Title } from '@/components/ui';
import { type Key, useText } from '@/lib/i18n';
import { to } from '@/lib/path';

export default function ErrorPage({ status }: { status: number }) {
    const { t } = useText();
    const kind = [403, 404, 429, 503].includes(status) ? status : 500;

    return (
        <>
            <Head title={t(`error.${kind}` as Key)} />
            <Title note={t(`error.${kind}_note` as Key)}>{t(`error.${kind}` as Key)}</Title>
            <ButtonLink href={to('/')}>{t('error.home')}</ButtonLink>
        </>
    );
}
