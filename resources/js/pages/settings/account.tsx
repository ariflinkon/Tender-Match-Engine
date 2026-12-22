import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Form } from '@/components/form';
import { Button, ButtonAnchor, ButtonLink, Dialog, Facts, Section, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

export default function Account({ canExport, accountUrl }: { canExport: boolean; accountUrl: string }) {
    const { t } = useText();
    const { auth, company, digits, locale } = usePage<Shared>().props;
    const [deleting, setDeleting] = useState(false);
    const consent = (allow: boolean) => router.post(to('/support-consent'), { allow }, { preserveScroll: true });

    return (
        <>
            <Head title={t('nav.settings')} />
            <Title
                actions={
                    <>
                        <ButtonLink look="plain" href={to('/settings/alerts')}>
                            {t('alerts.settings')}
                        </ButtonLink>
                        {company?.role === 'owner' && (
                            <ButtonLink look="plain" href={to('/companies/new')}>
                                {t('account.add_company')}
                            </ButtonLink>
                        )}
                    </>
                }
            >
                {t('nav.settings')}
            </Title>
            <Section title={t('account.look')}>
                <div className="sheet p-4 sm:p-6">
                    <Form
                        columns
                        action="/settings/account"
                        method="patch"
                        values={{ locale, digits }}
                        fields={[
                            {
                                name: 'locale',
                                label: t('account.language'),
                                type: 'select',
                                options: [
                                    { value: 'bn', label: 'বাংলা' },
                                    { value: 'en', label: 'English' },
                                ],
                            },
                            {
                                name: 'digits',
                                label: t('account.digits'),
                                type: 'select',
                                options: [
                                    { value: 'bn', label: '১২৩' },
                                    { value: 'en', label: '123' },
                                ],
                            },
                        ]}
                    />
                </div>
            </Section>
            <Section title={t('account.details')} note={t('account.details_note')}>
                <Facts
                    rows={[
                        [t('auth.name'), auth.user?.name],
                        [t('auth.email'), auth.user?.email],
                    ]}
                />
                <ButtonAnchor look="plain" className="mt-3" href={accountUrl}>
                    {t('account.open_site')}
                </ButtonAnchor>
            </Section>
            {company?.role === 'owner' && (
                <Section title={t('account.support')} note={t('account.support_note')}>
                    <div className="flex flex-wrap gap-2">
                        <Button look="plain" onClick={() => consent(true)}>
                            {t('account.support_allow')}
                        </Button>
                        <Button look="quiet" onClick={() => consent(false)}>
                            {t('account.support_stop')}
                        </Button>
                    </div>
                </Section>
            )}
            <Section title={t('account.data')} note={t('account.data_note')}>
                <div className="flex flex-wrap items-center gap-3">
                    {canExport && (
                        <ButtonAnchor look="plain" href={to('/settings/export')}>
                            {t('account.export')}
                        </ButtonAnchor>
                    )}
                    <Button look="danger" onClick={() => setDeleting(true)}>
                        {t('account.delete')}
                    </Button>
                </div>
            </Section>
            <Dialog title={t('account.delete')} open={deleting} onClose={() => setDeleting(false)}>
                <p className="mb-4">{t('account.delete_note')}</p>
                <Form
                    action="/settings/account"
                    method="delete"
                    look="danger"
                    submit={t('account.delete')}
                    fields={[{ name: 'confirm', label: t('account.delete_confirm'), hint: auth.user?.email, autoComplete: 'off' }]}
                />
            </Dialog>
        </>
    );
}
