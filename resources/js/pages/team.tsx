import { Head, router, usePage } from '@inertiajs/react';
import { Form } from '@/components/form';
import { Button, Notice, Section, Table, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

interface Props {
    members: { id: number; name: string; email: string; role: string }[];
    invitations: { id: number; email: string; role: string; expires_at: string }[];
    limit: number | null;
}

export default function Team({ members, invitations, limit }: Props) {
    const { t, label, date } = useText();
    const { flash } = usePage<Shared>().props;
    const roles = ['manager', 'member'].map((value) => ({ value, label: label('role', value) }));

    return (
        <>
            <Head title={t('nav.team')} />
            <Title note={limit === null ? undefined : t('team.limit', { used: members.length + invitations.length, limit })}>
                {t('nav.team')}
            </Title>
            {flash.invite_link && (
                <Notice className="mb-6">
                    <p>{t('team.link_once')}</p>
                    <code className="mt-1 block font-mono text-sm break-all select-all">{flash.invite_link}</code>
                </Notice>
            )}
            <Section title={t('team.members')}>
                <Table
                    head={[t('auth.name'), t('auth.email'), t('team.role'), '']}
                    rows={members.map((member) => [
                        member.name,
                        member.email,
                        member.role === 'owner' ? (
                            label('role', 'owner')
                        ) : (
                            <select
                                key="role"
                                className="field w-auto"
                                aria-label={t('team.role')}
                                value={member.role}
                                onChange={(event) =>
                                    router.patch(to(`/team/${member.id}`), { role: event.target.value }, { preserveScroll: true })
                                }
                            >
                                {roles.map((role) => (
                                    <option key={role.value} value={role.value}>
                                        {role.label}
                                    </option>
                                ))}
                            </select>
                        ),
                        member.role !== 'owner' && (
                            <Button
                                key="remove"
                                look="quiet"
                                onClick={() => router.delete(to(`/team/${member.id}`), { preserveScroll: true })}
                            >
                                {t('common.remove')}
                            </Button>
                        ),
                    ])}
                />
                <p className="mt-2 text-sm text-soft">{t('team.roles_note')}</p>
            </Section>
            {invitations.length > 0 && (
                <Section title={t('team.waiting')}>
                    <Table
                        head={[t('auth.email'), t('team.role'), t('team.until'), '']}
                        rows={invitations.map((item) => [
                            item.email,
                            label('role', item.role),
                            date(item.expires_at),
                            <Button
                                key="cancel"
                                look="quiet"
                                onClick={() => router.delete(to(`/team/invitations/${item.id}`), { preserveScroll: true })}
                            >
                                {t('common.cancel')}
                            </Button>,
                        ])}
                    />
                </Section>
            )}
            <Section title={t('team.invite')}>
                <div className="sheet max-w-xl p-5">
                    <Form
                        reset
                        action="/team/invitations"
                        submit={t('team.invite')}
                        fields={[
                            { name: 'email', label: t('auth.email'), type: 'email' },
                            { name: 'role', label: t('team.role'), type: 'select', options: roles },
                        ]}
                    />
                </div>
            </Section>
        </>
    );
}
