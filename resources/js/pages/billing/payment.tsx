import { Head, router } from '@inertiajs/react';
import { useEffect } from 'react';
import { ButtonLink, Facts, Notice, Title } from '@/components/ui';
import { type Key, useText } from '@/lib/i18n';
import { to } from '@/lib/path';

interface Props {
    payment: { id: number; status: string; amount: string; plan: string; months: number; reference: string; invoice: number | null };
}

export default function Payment({ payment }: Props) {
    const { t, money, label } = useText();
    const paid = payment.status === 'paid';

    // The gateway can take a moment, so a pending payment is asked about again a few times.
    useEffect(() => {
        if (payment.status !== 'pending') {
            return;
        }
        let tries = 0;
        const timer = setInterval(() => (++tries > 6 ? clearInterval(timer) : router.reload({ only: ['payment'] })), 5000);

        return () => clearInterval(timer);
    }, [payment.status]);

    return (
        <>
            <Head title={t('billing.payment')} />
            <Title>{t('billing.payment')}</Title>
            <Notice tone={paid ? 'good' : payment.status === 'pending' ? 'note' : 'stop'} className="mb-6">
                {t(`billing.result_${['paid', 'pending', 'refunded'].includes(payment.status) ? payment.status : 'failed'}` as Key)}
            </Notice>
            <Facts
                rows={[
                    [t('billing.plan'), `${payment.plan}, ${t('common.months', { n: payment.months })}`],
                    [t('billing.amount'), money(payment.amount)],
                    [t('billing.state'), label('payment', payment.status)],
                    [
                        t('billing.reference'),
                        <span key="reference" className="font-mono text-sm">
                            {payment.reference}
                        </span>,
                    ],
                ]}
            />
            <div className="mt-6 flex flex-wrap gap-2">
                {payment.invoice && <ButtonLink href={to(`/billing/invoices/${payment.invoice}`)}>{t('billing.invoice')}</ButtonLink>}
                <ButtonLink look="plain" href={to(paid ? '/dashboard' : '/billing')}>
                    {t(paid ? 'nav.today' : 'billing.again')}
                </ButtonLink>
            </div>
        </>
    );
}
