import { Head, Link } from '@inertiajs/react';
import { GapBar } from '@/components/gap-bar';
import { PlanFeatures } from '@/components/plans';
import { VerdictTag } from '@/components/tender';
import { ButtonLink, Tag } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Plan } from '@/types';

export default function Home({ plans }: { plans: Plan[] }) {
    const { t, money } = useText();

    return (
        <>
            <Head>
                <title>{t('home.title')}</title>
                <meta head-key="description" name="description" content={t('home.promise')} />
            </Head>
            <section className="bg-rail text-[#e8f0ec]">
                <div className="mx-auto grid max-w-6xl gap-10 px-4 py-12 sm:px-6 lg:grid-cols-[1.1fr_1fr] lg:items-center lg:py-20">
                    <div>
                        <h1 className="text-3xl leading-tight sm:text-4xl lg:text-[2.75rem]">{t('home.promise')}</h1>
                        <p className="mt-5 max-w-xl text-lg opacity-85">{t('home.lead')}</p>
                        <div className="mt-8 flex flex-wrap items-center gap-3">
                            <Link
                                href={to('/register')}
                                className="inline-flex min-h-12 items-center rounded-md bg-[#4fc3b5] px-6 font-semibold text-[#06201f] hover:brightness-110"
                            >
                                {t('home.start')}
                            </Link>
                            <Link
                                href={to('/demo')}
                                className="inline-flex min-h-12 items-center rounded-md border border-white/50 px-6 font-semibold hover:bg-white/10"
                            >
                                {t('home.see_demo')}
                            </Link>
                        </div>
                        <p className="mt-4 text-sm opacity-80">{t('home.trial')}</p>
                    </div>
                    <div className="sheet p-5 text-ink sm:p-7">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <Tag tone="gap">{t('home.example')}</Tag>
                            <VerdictTag verdict="GAP_LIKELY" />
                        </div>
                        <div className="grid gap-6">
                            <GapBar label={t('need.liquid_assets')} min="6500000" have="4000000" short="2500000" status="gap" />
                            <GapBar label={t('need.turnover')} min="20000000" have="26000000" short={null} status="good" />
                            <GapBar label={t('need.capacity')} min="18000000" have="31000000" short={null} status="good" />
                        </div>
                        <p className="mt-5 border-t border-line pt-4">{t('home.example_next')}</p>
                    </div>
                </div>
            </section>

            <section className="mx-auto max-w-6xl px-4 py-14 sm:px-6">
                <h2 className="mb-8 text-2xl sm:text-3xl">{t('home.how')}</h2>
                <ol className="grid gap-x-10 gap-y-8 md:grid-cols-3">
                    {([1, 2, 3] as const).map((step) => (
                        <li key={step} className="border-t-2 border-ink pt-4">
                            <h3 className="text-xl">{t(`home.step${step}`)}</h3>
                            <p className="mt-2 text-soft">{t(`home.step${step}_note`)}</p>
                        </li>
                    ))}
                </ol>
            </section>

            <section className="border-y border-line bg-sheet">
                <div className="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:px-6 lg:grid-cols-2">
                    <div>
                        <h2 className="text-2xl sm:text-3xl">{t('home.honest')}</h2>
                        <p className="mt-3 max-w-lg text-soft">{t('home.honest_note')}</p>
                    </div>
                    <ul className="grid gap-4">
                        {([1, 2, 3, 4] as const).map((item) => (
                            <li key={item} className="border-l-4 border-gecko pl-4">
                                {t(`home.point${item}`)}
                            </li>
                        ))}
                    </ul>
                </div>
            </section>

            {plans.length > 0 && (
                <section id="plans" className="mx-auto max-w-6xl px-4 py-14 sm:px-6">
                    <h2 className="text-2xl sm:text-3xl">{t('home.plans')}</h2>
                    <p className="mt-2 mb-7 text-soft">{t('home.trial')}</p>
                    <div className="sheet grid divide-y divide-line lg:grid-cols-3 lg:divide-x lg:divide-y-0">
                        {plans.map((plan) => (
                            <div key={plan.id} className="flex flex-col gap-4 p-6">
                                <h3 className="text-xl">{plan.name}</h3>
                                <p>
                                    <span className="font-display text-3xl font-bold">{money(plan.prices['1'])}</span>{' '}
                                    <span className="text-soft">{t('home.a_month')}</span>
                                </p>
                                <PlanFeatures features={plan.features} />
                                <ButtonLink look="plain" className="mt-auto" href={to('/register')}>
                                    {t('home.start')}
                                </ButtonLink>
                            </div>
                        ))}
                    </div>
                    <p className="mt-4 text-soft">{t('home.longer')}</p>
                </section>
            )}
        </>
    );
}
