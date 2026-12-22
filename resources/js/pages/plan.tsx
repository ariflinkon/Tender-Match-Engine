import { Head } from '@inertiajs/react';
import { Crown } from 'lucide-react';
import { PlanFeatures } from '@/components/plans';
import { ButtonAnchor, Section, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import type { Access } from '@/types';

export default function Plan({ access, links }: { access: Access; links: { plans: string; orders: string } }) {
    const { t, date, left } = useText();
    const limit = access.features.analyses;

    return (
        <>
            <Head title={t('nav.plan')} />
            <Title note={t('plan.note')}>{t('nav.plan')}</Title>
            <section className="deep mb-8 grid gap-6 rounded-3xl p-6 sm:p-8 md:grid-cols-[1fr_auto] md:items-end">
                <div>
                    <p className="inline-flex items-center gap-2 rounded-full bg-lime px-3 py-1 text-sm font-semibold text-rail">
                        <Crown className="size-4" aria-hidden />
                        {t(`access_state.${access.state}`)}
                    </p>
                    <h2 className="mt-4 text-4xl font-bold">{access.plan ?? t('plan.none')}</h2>
                    {access.ends_at && (
                        <p className="mt-1 opacity-85">
                            {access.state === 'read_only'
                                ? t('plan.ended', { date: date(access.ends_at) })
                                : `${t('plan.until', { date: date(access.ends_at) })} · ${left(access.ends_at)}`}
                        </p>
                    )}
                    {access.plan && (
                        <p className="mt-1 opacity-85">
                            {limit === null ? t('feature.analyses_all') : t('plan.used', { used: access.analyses_used, limit: limit ?? 0 })}
                        </p>
                    )}
                </div>
                <div className="flex flex-wrap gap-3">
                    <a
                        href={links.plans}
                        className="inline-flex min-h-12 items-center rounded-xl bg-lime px-5 font-semibold text-rail hover:brightness-95"
                    >
                        {t(access.state === 'active' ? 'plan.renew' : 'plan.choose')}
                    </a>
                    <a
                        href={links.orders}
                        className="inline-flex min-h-12 items-center rounded-xl border border-white/25 px-5 font-semibold hover:bg-white/10"
                    >
                        {t('plan.orders')}
                    </a>
                </div>
            </section>
            {access.plan && (
                <Section title={t('plan.holds')}>
                    <div className="sheet p-5 sm:p-6">
                        <PlanFeatures features={access.features} />
                    </div>
                </Section>
            )}
            {!access.plan && <ButtonAnchor href={links.plans}>{t('plan.choose')}</ButtonAnchor>}
        </>
    );
}
