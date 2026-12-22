import { Head, router } from '@inertiajs/react';
import { Form } from '@/components/form';
import { CollectorHealth, type Health } from '@/components/health';
import { Button, Notice, Section, Table, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

type Run = NonNullable<Health['last_run']> & { id: number };

export default function Collector({ health, runs }: { health: Health; runs: Run[] }) {
    const { t, num, label, time } = useText();
    const running = health.circuit === 'running';

    return (
        <>
            <Head title={t('admin.collector')} />
            <Title>{t('admin.collector')}</Title>
            {!running && (
                <Notice tone="gap" className="mb-6">
                    {t('admin.resume_note')}
                </Notice>
            )}
            <Section title={t('admin.health')}>
                <CollectorHealth health={health} />
            </Section>
            <Section title={t(running ? 'admin.pause' : 'admin.resume')}>
                <div className="sheet max-w-xl p-5">
                    <Form
                        key={health.circuit}
                        action="/admin/collector/switch"
                        submit={t(running ? 'admin.pause' : 'admin.resume')}
                        look={running ? 'danger' : 'main'}
                        values={{ action: running ? 'pause' : 'resume' }}
                        fields={[{ name: 'reason', label: t('admin.reason') }]}
                    />
                </div>
            </Section>
            {running && (
                <Section title={t('admin.run_now')}>
                    <div className="flex flex-wrap gap-2">
                        {['light', 'sweep', 'recheck', 'amendments'].map((kind) => (
                            <Button
                                key={kind}
                                look="plain"
                                onClick={() => router.post(to('/admin/collector/run'), { kind }, { preserveScroll: true })}
                            >
                                {label('run', kind)}
                            </Button>
                        ))}
                    </div>
                </Section>
            )}
            <Section title={t('admin.runs')}>
                <Table
                    empty={t('admin.no_runs')}
                    head={[
                        t('admin.at'),
                        t('admin.kind'),
                        t('admin.state'),
                        t('admin.pages'),
                        t('admin.found'),
                        t('admin.failed'),
                        t('admin.reason'),
                    ]}
                    rows={runs.map((run) => [
                        time(run.created_at),
                        label('run', run.kind),
                        label('run_state', run.status),
                        num(run.pages),
                        num(run.found),
                        num(run.failed),
                        run.note,
                    ])}
                />
            </Section>
        </>
    );
}
