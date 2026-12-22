import { Link, router } from '@inertiajs/react';
import { CircleAlert, CircleCheck, CircleDashed, Clock, ListChecks } from 'lucide-react';
import { Button, Section, Tag, type Tone } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

export interface Guide {
    papers: {
        key: string;
        title: string;
        note: string;
        state: 'ready' | 'expires' | 'missing' | 'make';
        expires_on: string | null;
    }[];
    steps: { key: string; title: string; note: string; at: string | null }[];
}

const looks: Record<Guide['papers'][number]['state'], [Tone, typeof Clock]> = {
    ready: ['good', CircleCheck],
    expires: ['gap', Clock],
    missing: ['gap', CircleAlert],
    make: ['dull', CircleDashed],
};

/** The papers to gather and the steps to submit, against what the company has already put in its document list. */
export function SubmissionGuide({ guide, tender, live, readOnly }: { guide: Guide; tender: number; live: boolean; readOnly: boolean }) {
    const { t, num, date, time } = useText();
    const ready = guide.papers.filter((paper) => paper.state === 'ready').length;

    return (
        <>
            <Section
                id="papers"
                title={t('guide.papers')}
                note={t('guide.papers_note')}
                actions={<Tag tone={ready > 0 ? 'good' : 'dull'}>{t('guide.ready', { n: ready, total: guide.papers.length })}</Tag>}
            >
                <ul className="sheet divide-y divide-line overflow-hidden">
                    {guide.papers.map((paper) => {
                        const [tone, Icon] = looks[paper.state];

                        return (
                            <li
                                key={paper.key}
                                className="grid gap-x-4 gap-y-1.5 px-4 py-3.5 sm:grid-cols-[1fr_auto] sm:items-center sm:px-5"
                            >
                                <div>
                                    <p className="font-semibold">{paper.title}</p>
                                    <p className="text-sm text-soft">{paper.note}</p>
                                </div>
                                <Tag tone={tone}>
                                    <Icon className="size-4 shrink-0" aria-hidden />
                                    {paper.state === 'expires' && paper.expires_on
                                        ? t('guide.state_expires', { date: date(paper.expires_on) })
                                        : t(`guide.state_${paper.state}`)}
                                </Tag>
                            </li>
                        );
                    })}
                </ul>
                <p className="mt-3">
                    <Link className="link" href={to('/documents')}>
                        {t('guide.add_papers')}
                    </Link>
                </p>
            </Section>
            <Section id="steps" title={t('guide.steps')} note={t('guide.steps_note')}>
                <ol className="sheet p-5 sm:p-6">
                    {guide.steps.map((step, index) => {
                        const past = step.at !== null && new Date(step.at) < new Date();

                        return (
                            <li
                                key={step.key}
                                className={`relative grid grid-cols-[2.25rem_1fr] gap-x-4 pb-6 last:pb-0 ${past ? 'opacity-60' : ''}`}
                            >
                                {index < guide.steps.length - 1 && (
                                    <span aria-hidden className="absolute top-9 bottom-0 left-[1.06rem] w-0.5 bg-line" />
                                )}
                                <span className="grid size-9 place-items-center rounded-full bg-teal font-display font-bold text-on-teal">
                                    {num(index + 1)}
                                </span>
                                <div className="pt-1">
                                    <p className="font-semibold">{step.title}</p>
                                    {step.at && (
                                        <p className="text-sm font-medium text-gap">
                                            {time(step.at)}
                                            {past && ` (${t('guide.past')})`}
                                        </p>
                                    )}
                                    <p className="text-sm text-soft">{step.note}</p>
                                </div>
                            </li>
                        );
                    })}
                </ol>
                {live && !readOnly && (
                    <Button className="mt-4" onClick={() => router.post(to(`/tenders/${tender}/plan`))}>
                        <ListChecks className="size-5" aria-hidden />
                        {t('guide.make_tasks')}
                    </Button>
                )}
            </Section>
        </>
    );
}
