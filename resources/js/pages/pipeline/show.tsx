import { Head, Link, router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { Form } from '@/components/form';
import { Estimate } from '@/components/tender';
import { ButtonAnchor, Section, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { TenderRow } from '@/types';

interface Props {
    stages: string[];
    team: boolean;
    members: { id: number; name: string }[];
    tender: TenderRow;
    project_url: string | null;
    item: {
        id: number;
        stage: string;
        owner_id: number | null;
        decision: string | null;
        decision_reason: string | null;
        outcome: string | null;
        security_deadline: string | null;
        notes: { id: number; body: string; by: string | null; at: string }[];
        checklist: { id: number; label: string; due_on: string | null; done: boolean }[];
    };
}

export default function PipelineItem({ stages, team, members, tender, project_url, item }: Props) {
    const { t, label, time, date, left } = useText();
    const options = (group: string, codes: string[]) => codes.map((value) => ({ value, label: label(group, value) }));

    return (
        <>
            <Head title={tender.title} />
            <Title
                note={
                    <span className="flex flex-wrap gap-x-4">
                        <Estimate row={tender} />
                        <span>{left(tender.closes_at)}</span>
                        <Link className="link" href={to(`/tenders/${tender.id}`)}>
                            {t('pipeline.see_tender')}
                        </Link>
                    </span>
                }
            >
                {tender.title}
            </Title>
            <Section title={t('pipeline.plan')}>
                <div className="sheet p-4 sm:p-6">
                    <Form
                        key={item.stage}
                        columns
                        action={`/pipeline/${item.id}`}
                        method="patch"
                        values={{
                            ...Object.fromEntries(
                                (['stage', 'decision', 'decision_reason', 'outcome', 'security_deadline'] as const).map((key) => [
                                    key,
                                    item[key],
                                ]),
                            ),
                            ...(team ? { owner_id: item.owner_id } : {}),
                        }}
                        fields={[
                            { name: 'stage', label: t('pipeline.stage'), type: 'select', options: options('stage', stages) },
                            ...(team
                                ? [
                                      {
                                          name: 'owner_id',
                                          label: t('pipeline.owner'),
                                          type: 'select' as const,
                                          optional: true,
                                          options: members.map((member) => ({ value: String(member.id), label: member.name })),
                                      },
                                  ]
                                : []),
                            {
                                name: 'security_deadline',
                                label: t('pipeline.deposit'),
                                type: 'datetime-local',
                                optional: true,
                                hint: t('pipeline.deposit_why'),
                            },
                            {
                                name: 'decision',
                                label: t('pipeline.decision'),
                                type: 'select',
                                optional: true,
                                options: options('decision', ['go', 'no_go']),
                            },
                            { name: 'decision_reason', label: t('pipeline.reason'), type: 'textarea', when: (data) => !!data.decision },
                            {
                                name: 'outcome',
                                label: t('pipeline.outcome'),
                                type: 'select',
                                optional: true,
                                options: options('outcome', ['won', 'lost', 'cancelled']),
                                when: (data) => data.stage === 'result',
                            },
                        ]}
                    />
                </div>
            </Section>
            {project_url && (
                <Section title={t('pipeline.won')}>
                    <div className="sheet p-4 sm:p-6">
                        <p className="mb-4 max-w-prose">{t('pipeline.won_text')}</p>
                        <ButtonAnchor href={project_url} target="_blank" rel="noreferrer">
                            {t('pipeline.make_project')}
                        </ButtonAnchor>
                    </div>
                </Section>
            )}
            <Section title={t('pipeline.tasks')}>
                {item.checklist.length > 0 && (
                    <ul className="sheet mb-4 divide-y divide-line">
                        {item.checklist.map((task) => (
                            <li key={task.id} className="flex items-center gap-2 px-4 py-1">
                                <label className="flex min-h-11 flex-1 cursor-pointer items-center gap-3">
                                    <input
                                        type="checkbox"
                                        className="size-5 shrink-0 accent-teal"
                                        checked={task.done}
                                        onChange={() => router.patch(to(`/tasks/${task.id}`), {}, { preserveScroll: true })}
                                    />
                                    <span className={task.done ? 'text-soft line-through' : ''}>{task.label}</span>
                                    {task.due_on && <span className="ml-auto text-sm text-soft">{date(task.due_on)}</span>}
                                </label>
                                <button
                                    type="button"
                                    className="inline-flex size-11 items-center justify-center rounded text-stop hover:bg-sunk"
                                    aria-label={t('common.remove_named', { name: task.label })}
                                    onClick={() => router.delete(to(`/tasks/${task.id}`), { preserveScroll: true })}
                                >
                                    <Trash2 className="size-5" aria-hidden />
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <Form
                    reset
                    columns
                    action={`/pipeline/${item.id}/tasks`}
                    submit={t('pipeline.add_task')}
                    fields={[
                        { name: 'label', label: t('pipeline.task') },
                        { name: 'due_on', label: t('pipeline.due'), type: 'date', optional: true },
                    ]}
                />
            </Section>
            <Section title={t('pipeline.notes')}>
                <Form
                    reset
                    action={`/pipeline/${item.id}/notes`}
                    submit={t('pipeline.add_note')}
                    fields={[{ name: 'body', label: t('pipeline.new_note'), type: 'textarea' }]}
                />
                <ul className="mt-5 grid gap-4">
                    {item.notes.map((note) => (
                        <li key={note.id} className="border-l-2 border-gecko pl-4">
                            <p className="wrap-anywhere whitespace-pre-line">{note.body}</p>
                            <p className="mt-1 text-sm text-soft">{[note.by, time(note.at)].filter(Boolean).join(' · ')}</p>
                        </li>
                    ))}
                </ul>
            </Section>
        </>
    );
}
