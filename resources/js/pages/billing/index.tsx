import { Head, Link, router, useHttp, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { PlanFeatures } from '@/components/plans';
import { FieldRow } from '@/components/form';
import { Button, Facts, Notice, Section, Table, Tag, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Access, Plan, Shared } from '@/types';

interface Props {
    plans: Plan[];
    access: Access;
    online: boolean;
    payments: {
        id: number;
        plan: string;
        months: number;
        amount: string;
        status: string;
        at: string;
        invoice: number | null;
        invoice_no: string | null;
    }[];
}
interface Quote {
    price: string;
    credit: string;
    discount: string;
    total: string;
}

export default function Billing({ plans, access, online, payments }: Props) {
    const { t, label, money, date, left } = useText();
    const { supportEmail, errors } = usePage<Shared>().props;
    const [months, setMonths] = useState('1');
    const [plan, setPlan] = useState<Plan | null>(null);
    const [coupon, setCoupon] = useState('');
    const [quote, setQuote] = useState<Quote | null>(null);
    const http = useHttp<Record<string, any>, Quote>({});

    function price(chosen: Plan, term = months, code = coupon) {
        setPlan(chosen);
        http.transform(() => ({ plan: chosen.id, months: Number(term), coupon: code }));
        void http.post(to('/billing/quote'), { onSuccess: (data) => setQuote(data), onError: () => setQuote(null) });
    }

    return (
        <>
            <Head title={t('nav.billing')} />
            <Title>{t('nav.billing')}</Title>
            <Section title={t('billing.now')}>
                <Facts
                    rows={[
                        [t('billing.plan'), access.plan ?? t('billing.no_plan')],
                        [
                            t('billing.state'),
                            <Tag key="state" tone={access.state === 'read_only' ? 'stop' : access.state === 'grace' ? 'gap' : 'good'}>
                                {label('access_state', access.state)}
                            </Tag>,
                        ],
                        [t('billing.ends'), access.ends_at && `${date(access.ends_at)} (${left(access.ends_at)})`],
                        [
                            t('billing.analyses'),
                            access.features.analyses === null
                                ? t('billing.unlimited')
                                : t('billing.used_of', { used: access.analyses_used, limit: access.features.analyses ?? 0 }),
                        ],
                    ]}
                />
            </Section>
            <Section title={t('billing.choose')} note={t('billing.renew_note')}>
                <div className="mb-4 flex flex-wrap gap-2" role="group" aria-label={t('billing.term')}>
                    {Object.keys(plans[0]?.prices ?? {}).map((term) => (
                        <label
                            key={term}
                            className="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-edge bg-sheet px-4 has-checked:border-teal has-checked:bg-note-wash"
                        >
                            <input
                                type="radio"
                                name="term"
                                className="accent-teal"
                                checked={months === term}
                                onChange={() => {
                                    setMonths(term);
                                    if (plan) {
                                        price(plan, term);
                                    }
                                }}
                            />
                            {t('common.months', { n: term })}
                        </label>
                    ))}
                </div>
                <div className="sheet grid divide-y divide-line lg:grid-cols-3 lg:divide-x lg:divide-y-0">
                    {plans.map((item) => (
                        <div key={item.id} className="flex flex-col gap-3 p-5">
                            <h3 className="text-xl">{item.name}</h3>
                            <p className="font-display text-2xl font-bold">{money(item.prices[months])}</p>
                            <PlanFeatures features={item.features} />
                            <Button look={plan?.id === item.id ? 'main' : 'plain'} className="mt-auto" onClick={() => price(item)}>
                                {t(plan?.id === item.id ? 'billing.chosen' : 'billing.pick')}
                            </Button>
                        </div>
                    ))}
                </div>
                {plan && (
                    <div className="sheet mt-5 max-w-xl p-5">
                        <div className="mb-4 flex items-end gap-2">
                            <div className="flex-1">
                                <FieldRow
                                    field={{ name: 'coupon', label: t('billing.coupon'), optional: true }}
                                    value={coupon}
                                    onChange={setCoupon}
                                    error={http.errors.coupon}
                                />
                            </div>
                            <Button look="plain" onClick={() => price(plan)}>
                                {t('billing.apply')}
                            </Button>
                        </div>
                        {quote && (
                            <Facts
                                rows={[
                                    [`${plan.name}, ${t('common.months', { n: months })}`, money(quote.price)],
                                    [t('billing.discount'), Number(quote.discount) > 0 && `− ${money(quote.discount)}`],
                                    [t('billing.credit'), Number(quote.credit) > 0 && `− ${money(quote.credit)}`],
                                    [t('billing.total'), <strong key="total">{money(quote.total)}</strong>],
                                ]}
                            />
                        )}
                        {errors.plan && (
                            <Notice tone="stop" className="mt-4">
                                {errors.plan}
                            </Notice>
                        )}
                        <div className="mt-4">
                            {online ? (
                                <Button
                                    disabled={!quote || http.processing}
                                    onClick={() => router.post(to('/billing/checkout'), { plan: plan.id, months: Number(months), coupon })}
                                >
                                    {t('billing.pay')}
                                </Button>
                            ) : (
                                <Notice>
                                    {t('billing.offline')}{' '}
                                    <a className="link" href={`mailto:${supportEmail}`}>
                                        {supportEmail}
                                    </a>
                                </Notice>
                            )}
                        </div>
                    </div>
                )}
            </Section>
            <Section title={t('billing.history')}>
                <Table
                    empty={t('billing.no_history')}
                    head={[t('billing.date'), t('billing.plan'), t('billing.amount'), t('billing.state'), t('billing.invoice')]}
                    rows={payments.map((item) => [
                        date(item.at),
                        `${item.plan}, ${t('common.months', { n: item.months })}`,
                        money(item.amount),
                        label('payment', item.status),
                        item.invoice && (
                            <Link key="invoice" className="link" href={to(`/billing/invoices/${item.invoice}`)}>
                                {item.invoice_no}
                            </Link>
                        ),
                    ])}
                />
            </Section>
        </>
    );
}
