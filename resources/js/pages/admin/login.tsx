import { Head } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Title } from '@/components/ui';
import { useText } from '@/lib/i18n';

/** The code from the phone. The first visit shows the QR code to set it up. */
export default function AdminLogin({ qr }: { qr: string | null }) {
    const { t } = useText();

    return (
        <>
            <Head title={t('admin.code_title')} />
            <Title note={t(qr ? 'admin.code_first' : 'admin.code_note')}>{t('admin.code_title')}</Title>
            {qr && (
                <img
                    alt={t('admin.code_qr')}
                    className="mb-6 size-52 rounded-xl border border-line bg-white p-3"
                    src={`data:image/svg+xml;utf8,${encodeURIComponent(qr)}`}
                />
            )}
            <Form
                action="/admin/login"
                submit={t('admin.code_open')}
                fields={[{ name: 'code', label: t('admin.code'), inputMode: 'numeric', autoComplete: 'one-time-code' }]}
            />
        </>
    );
}
