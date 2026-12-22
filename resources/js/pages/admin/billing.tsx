import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Form } from '@/components/form';
import { Button, Dialog, Facts, Pages, Section, Table, Tag, Title } from '@/components/ui';
import { type Key, useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Page } from '@/types';

interface PlanRow {
    id: number;
    code: string;
    name: string;
    monthly_price: string;
    active: boolean;
    features: { feature: string; limit: number | null }[];
}
interface Props {
    plans: PlanRow[];
    coupons: { id: number; code: string; percent_off: number; uses: number; max_uses: number | null; expires_at: string | null }[];
    vat: number;
    payments: Page<{
        id: number;
        amount: string;
        status: string;
        months: number;
        gateway: string;
        created_at: string;
        plan: { name: string };
        company: { id: number; name: string };
        invoice: { number: string } | null;
    }>;
    gateway: { name: string; ready: boolean };
    license_ready: boolean;
    mismatches: { id: number; status: string; last_error: string | null; company: { id: number; name: string } }[];
}

export default function AdminBilling({ plans, coupons, vat, payments, gateway, license_ready, mismatches }: Props) {
    const { t, num, label, money, date } = useText();
    const [editing, setEditing] = useState<PlanRow | null>(null);
    const ready = (on: boolean) => <Tag tone={on ? 'good' : 'gap'}>{t(on ? 'admin.ready' : 'admin.not_ready')}</Tag>;

    return (
        <>
            <Head title={t('admin.billing')} />
            <Title>{t('admin.billing')}</Title>
            <Section title={t('admin.connections')}>
                <Facts
                    rows={[
                        [`${t('admin.gateway')} (${gateway.name})`, ready(gateway.ready)],
                        [t('admin.license'), ready(license_ready)],
                    ]}
                />
                {mismatches.length > 0 && (
                    <div className="mt-4">
                        <Table
                            head={[t('admin.company'), t('admin.state'), t('admin.reason')]}
                            rows={mismatches.map((item) => [item.company.name, item.status, item.last_error])}
                        />
                    </div>
                )}
            </Section>
            <Section title={t('admin.plans')}>
                <Table
                    head={[t('billing.plan'), t('admin.monthly'), t('admin.limits'), t('admin.state'), '']}
                    rows={plans.map((plan) => [
                        plan.name,
                        money(plan.monthly_price),
                        plan.features
                            .map((item) => `${t(`limit.${item.feature}` as Key)}: ${item.limit === null ? '∞' : num(item.limit)}`)
                            .join(', '),
                        plan.active ? t('admin.active') : t('admin.hidden'),
                        <Button key="edit" look="quiet" onClick={() => setEditing(plan)}>
                            {t('common.edit')}
                        </Button>,
                    ])}
                />
            </Section>
            <Section title={t('admin.coupons')}>
                <Table
                    empty={t('common.none')}
                    head={[t('billing.coupon'), '%', t('admin.uses'), t('billing.ends'), '']}
                    rows={coupons.map((coupon) => [
                        coupon.code,
                        num(coupon.percent_off),
                        num(`${coupon.uses}${coupon.max_uses ? ` / ${coupon.max_uses}` : ''}`),
                        coupon.expires_at && date(coupon.expires_at),
                        <Button
                            key="end"
                            look="quiet"
                            onClick={() => router.delete(to(`/admin/billing/coupons/${coupon.id}`), { preserveScroll: true })}
                        >
                            {t('admin.end')}
                        </Button>,
                    ])}
                />
                <div className="sheet mt-4 max-w-2xl p-5">
                    <Form
                        reset
                        columns
                        action="/admin/billing/coupons"
                        submit={t('admin.add_coupon')}
                        fields={[
                            { name: 'code', label: t('billing.coupon') },
                            { name: 'percent_off', label: t('admin.percent'), type: 'number' },
                            { name: 'max_uses', label: t('admin.max_uses'), type: 'number', optional: true },
                            { name: 'expires_at', label: t('billing.ends'), type: 'date', optional: true },
                        ]}
                    />
                </div>
            </Section>
            <Section title={t('admin.vat')} note={t('admin.vat_note')}>
                <div className="sheet max-w-xs p-5">
                    <Form
                        action="/admin/billing/vat"
                        method="put"
                        values={{ vat: String(vat) }}
                        fields={[{ name: 'vat', label: '%', type: 'number' }]}
                    />
                </div>
            </Section>
            <Section title={t('billing.history')}>
                <Table
                    empty={t('billing.no_history')}
                    head={[
                        t('billing.date'),
                        t('admin.company'),
                        t('billing.plan'),
                        t('billing.amount'),
                        t('billing.state'),
                        t('billing.invoice'),
                    ]}
                    rows={payments.data.map((payment) => [
                        date(payment.created_at),
                        <Link key="company" className="link" href={to(`/admin/customers/${payment.company.id}`)}>
                            {payment.company.name}
                        </Link>,
                        `${payment.plan.name}, ${t('common.months', { n: payment.months })}`,
                        money(payment.amount),
                        `${label('payment', payment.status)} (${payment.gateway})`,
                        payment.invoice?.number,
                    ])}
                />
                <Pages page={payments} />
            </Section>
            <Dialog title={editing?.name ?? ''} open={editing !== null} onClose={() => setEditing(null)}>
                {editing && <PlanForm plan={editing} onDone={() => setEditing(null)} />}
            </Dialog>
        </>
    );
}

function PlanForm({ plan, onDone }: { plan: PlanRow; onDone: () => void }) {
    const { t } = useText();
    const [limits, setLimits] = useState<Record<string, string>>(
        Object.fromEntries(plan.features.map((item) => [item.feature, item.limit === null ? '' : String(item.limit)])),
    );

    return (
        <>
            <div className="mb-4 grid gap-3 sm:grid-cols-2">
                {Object.keys(limits).map((key) => (
                    <label key={key} className="grid gap-1">
                        <span className="font-medium">{t(`limit.${key}` as Key)}</span>
                        <input
                            className="field"
                            type="number"
                            min={0}
                            placeholder="∞"
                            value={limits[key]}
                            onChange={(event) => setLimits({ ...limits, [key]: event.target.value })}
                        />
                    </label>
                ))}
            </div>
            <Form
                key={JSON.stringify(limits)}
                action={`/admin/billing/plans/${plan.id}`}
                method="put"
                values={{
                    monthly_price: plan.monthly_price,
                    active: plan.active,
                    features: Object.fromEntries(Object.entries(limits).map(([key, value]) => [key, value === '' ? null : Number(value)])),
                }}
                fields={[
                    { name: 'monthly_price', label: t('admin.monthly'), type: 'number' },
                    { name: 'active', label: t('admin.active'), type: 'check' },
                ]}
                onDone={onDone}
            />
        </>
    );
}
