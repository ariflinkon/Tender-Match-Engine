import { Head, usePage } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { ButtonLink, Facts } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

interface Props {
    tender: { id: number; external_id: string; title: string; nature: string; district_text: string | null; closes_at: string };
}

/** What someone without a running package sees: the same open facts as the preview on geckox.net. */
export default function LockedTender({ tender }: Props) {
    const { t, label, time, left } = useText();
    const { company } = usePage<Shared>().props;

    return (
        <>
            <Head title={tender.title} />
            <h1 className="mb-5 text-xl wrap-anywhere sm:text-2xl">{tender.title}</h1>
            <Facts
                rows={[
                    ['ID', tender.external_id],
                    [t('fact.nature'), label('nature', tender.nature)],
                    [t('filter.district'), tender.district_text],
                    [t('date.closes_at'), `${time(tender.closes_at)} (${left(tender.closes_at)})`],
                ]}
            />
            <div className="deep mt-6 rounded-3xl p-7 text-center sm:p-10">
                <Lock className="mx-auto size-9 text-lime" aria-hidden />
                <h2 className="mt-3 text-2xl font-bold">{t('locked.title')}</h2>
                <p className="mx-auto mt-2 max-w-lg opacity-85">{t('locked.note')}</p>
                {company?.role === 'owner' && (
                    <ButtonLink href={to('/plan')} className="mt-6 !bg-lime !text-rail">
                        {t('plan.choose')}
                    </ButtonLink>
                )}
            </div>
        </>
    );
}
