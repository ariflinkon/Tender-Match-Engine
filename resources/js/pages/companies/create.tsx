import { Head, usePage } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import type { Shared } from '@/types';

export default function CreateCompany({ first }: { first: boolean }) {
    const { t } = useText();
    const { auth } = usePage<Shared>().props;

    return (
        <>
            <Head title={t('company.new')} />
            <Title note={first ? t('company.first_note') : undefined}>{t('company.new')}</Title>
            <Form
                action="/companies"
                submit={t('company.create')}
                values={{ phone: auth.user?.phone ?? '' }}
                fields={[
                    { name: 'name', label: t('company.name'), autoComplete: 'organization' },
                    { name: 'name_en', label: t('company.name_en'), optional: true, hint: t('company.name_en_hint') },
                    { name: 'phone', label: t('auth.phone'), type: 'tel', autoComplete: 'tel' },
                    { name: 'bin', label: t('company.bin'), optional: true, hint: t('company.bin_hint') },
                ]}
            />
        </>
    );
}
