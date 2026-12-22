import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Button } from '@/components/ui';
import { Brand } from '@/layouts/shared';
import { useText } from '@/lib/i18n';
import { group } from '@/lib/money';

interface Props {
    invoice: {
        number: string;
        lines: Record<string, any>[];
        subtotal: string;
        vat: string;
        total: string;
        issued_at: string;
        company: string;
        reference: string;
        status: string;
        vat_percent: number;
    };
}

/** In Bangla and English on one page, whatever language the reader uses. */
export default function Invoice({ invoice }: Props) {
    const { t } = useText();
    const amount = (value: string) => `Tk ${group(value)}`;
    const issued = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Dhaka', dateStyle: 'long' }).format(new Date(invoice.issued_at));

    return (
        <main className="mx-auto max-w-2xl px-5 py-8">
            <Head title={invoice.number} />
            <div className="no-print mb-6 flex gap-3">
                <Button onClick={() => window.print()}>
                    <Printer className="size-5" aria-hidden />
                    {t('report.print')}
                </Button>
                <Button look="plain" onClick={() => window.history.back()}>
                    {t('auth.back')}
                </Button>
            </div>
            <header className="mb-8 flex flex-wrap justify-between gap-4 border-b-2 border-ink pb-4">
                <div>
                    <Brand />
                    <p className="mt-1 text-sm">GeckoX Technology</p>
                </div>
                <div className="sm:text-right">
                    <h1 className="text-xl">চালান / Invoice</h1>
                    <p className="font-mono text-sm">{invoice.number}</p>
                    <p className="text-sm">{issued}</p>
                </div>
            </header>
            <p className="mb-6">
                <span className="text-soft">গ্রাহক / Customer</span>
                <br />
                <strong className="font-semibold">{invoice.company}</strong>
            </p>
            <table className="w-full text-left">
                <tbody className="divide-y divide-line border-y border-line">
                    {invoice.lines.map((line, index) => (
                        <tr key={index}>
                            <th scope="row" className="py-3 font-medium">
                                {line.plan} · {line.months} মাস / month{line.months > 1 ? 's' : ''}
                            </th>
                            <td className="py-3 text-right">{amount(line.amount)}</td>
                        </tr>
                    ))}
                    {Number(invoice.vat) > 0 && (
                        <>
                            <tr>
                                <th scope="row" className="py-3 font-medium">
                                    ভ্যাট ছাড়া / Before VAT
                                </th>
                                <td className="py-3 text-right">{amount(invoice.subtotal)}</td>
                            </tr>
                            <tr>
                                <th scope="row" className="py-3 font-medium">
                                    ভ্যাট / VAT ({invoice.vat_percent}%)
                                </th>
                                <td className="py-3 text-right">{amount(invoice.vat)}</td>
                            </tr>
                        </>
                    )}
                    <tr>
                        <th scope="row" className="py-3 text-lg font-bold">
                            মোট / Total
                        </th>
                        <td className="py-3 text-right text-lg font-bold">{amount(invoice.total)}</td>
                    </tr>
                </tbody>
            </table>
            <p className="mt-6 text-sm text-soft">
                {invoice.status === 'refunded' ? 'ফেরত দেওয়া হয়েছে / Refunded' : 'পরিশোধিত / Paid'} ·{' '}
                <span className="font-mono">{invoice.reference}</span>
            </p>
        </main>
    );
}
