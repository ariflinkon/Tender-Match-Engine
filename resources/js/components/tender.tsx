import { Link, router } from '@inertiajs/react';
import { Ban, Bookmark, BookmarkCheck, CircleAlert, CircleCheck, CircleHelp, Clock, FileSearch, FileText, Wrench } from 'lucide-react';
import { GapBar } from '@/components/gap-bar';
import { Tag, type Tone } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Check, TenderRow, Verdict } from '@/types';

const verdicts: Record<Verdict, [Tone, typeof Ban]> = {
    LIKELY: ['good', CircleCheck],
    GAP_LIKELY: ['gap', CircleAlert],
    NEEDS_DOC: ['note', FileSearch],
    BLOCKED: ['stop', Ban],
    MEETS: ['good', CircleCheck],
    FIXABLE: ['gap', Wrench],
    FAILS: ['stop', Ban],
    REVIEW: ['note', CircleHelp],
};

/** Colour, icon and words together, so no one has to rely on colour. */
export function VerdictTag({ verdict }: { verdict: Verdict }) {
    const { label } = useText();
    const [tone, Icon] = verdicts[verdict];

    return (
        <Tag tone={tone}>
            <Icon className="size-4 shrink-0" aria-hidden />
            {label('verdict', verdict)}
        </Tag>
    );
}

export function PredictedBar({ check, small }: { check: Check; small?: boolean }) {
    const { t, label } = useText();
    const stated = check.source === 'notice';
    const status = ({ above: 'good', between: 'between', below: 'gap', missing: 'unknown' } as const)[check.status];

    return (
        <GapBar
            label={label('need', check.key)}
            min={check.min}
            max={check.max}
            have={check.have}
            short={check.short}
            status={status}
            unit={check.key === 'experience_years' ? 'years' : 'money'}
            small={small}
            note={
                small
                    ? undefined
                    : [t(stated ? 'gap.stated' : 'gap.predicted'), label('source', check.source), check.clause].filter(Boolean).join(' · ')
            }
        />
    );
}

export function Estimate({ row }: { row: TenderRow }) {
    const { t, short, label } = useText();
    if (!row.estimate) {
        return <span className="text-soft">{label('confidence', row.estimate_confidence)}</span>;
    }

    return (
        <span>
            <span className="font-semibold">
                {row.estimate_confidence === 'security_bound' && `${t('estimate.at_least')} `}
                {short(row.estimate)}
            </span>{' '}
            {row.estimate_confidence !== 'exact' && (
                <span className="text-sm text-soft">({label('confidence', row.estimate_confidence)})</span>
            )}
        </span>
    );
}

export function TrackButton({ row }: { row: TenderRow }) {
    const { t } = useText();
    const Icon = row.tracked ? BookmarkCheck : Bookmark;

    return (
        <button
            type="button"
            aria-pressed={row.tracked}
            onClick={() =>
                row.tracked
                    ? router.delete(to(`/tenders/${row.id}/track`), { preserveScroll: true })
                    : router.post(to(`/tenders/${row.id}/track`), {}, { preserveScroll: true })
            }
            className="relative inline-flex min-h-11 items-center gap-1.5 rounded px-2 text-sm font-medium text-teal hover:bg-sunk"
        >
            <Icon className="size-5" aria-hidden />
            {t(row.tracked ? 'tender.tracked' : 'tender.track')}
        </button>
    );
}

export function TenderList({ rows }: { rows: TenderRow[] }) {
    const { t, time, left, num, label } = useText();

    return (
        <ol className="grid gap-3">
            {rows.map((row) => {
                const soon = row.live && new Date(row.closes_at).getTime() - Date.now() < 3 * 86_400_000;

                return (
                    <li
                        key={row.id}
                        className="sheet relative grid grid-cols-[4rem_1fr] overflow-hidden transition-colors hover:border-teal sm:grid-cols-[5rem_1fr]"
                    >
                        <div className="bg-note-wash pt-4 text-center">
                            {row.score === null ? (
                                <FileText className="mx-auto mt-1 size-6 text-soft" aria-hidden />
                            ) : (
                                <>
                                    <span className="block font-display text-2xl leading-none font-bold text-teal">{num(row.score)}</span>
                                    <span className="mt-1 block text-xs leading-tight text-soft">{t('tender.match')}</span>
                                </>
                            )}
                        </div>
                        <div className="min-w-0 px-3.5 py-4 sm:px-5">
                            <h3 className="text-lg leading-snug">
                                <Link href={to(`/tenders/${row.id}`)} className="line-clamp-3 wrap-anywhere after:absolute after:inset-0">
                                    {row.title}
                                </Link>
                            </h3>
                            <p className="mt-0.5 text-sm text-soft">
                                {[
                                    row.nature !== 'Works' && label('nature', row.nature),
                                    row.office,
                                    row.district_text,
                                    row.method,
                                    `ID ${row.external_id}`,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                            <div className="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1.5">
                                {row.verdict && <VerdictTag verdict={row.verdict} />}
                                <Estimate row={row} />
                                <span
                                    className={`inline-flex items-center gap-1.5 ${soon ? 'font-semibold text-gap' : ''}`}
                                    title={time(row.closes_at)}
                                >
                                    <Clock className="size-4" aria-hidden />
                                    {left(row.closes_at)}
                                </span>
                                {row.amendments > 0 && <Tag>{t('tender.amended', { n: row.amendments })}</Tag>}
                            </div>
                            {row.gap && (
                                <div className="mt-3 max-w-xl">
                                    <PredictedBar check={row.gap} small />
                                </div>
                            )}
                            <div className="-ml-2 mt-1 flex flex-wrap items-center justify-between gap-2">
                                <TrackButton row={row} />
                                {row.work_types.length > 0 && (
                                    <span className="text-sm text-soft">
                                        {row.work_types.map((code) => label('work', code)).join(', ')}
                                    </span>
                                )}
                            </div>
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}

/** The line every analysis page must carry. It stays in Bangla in both languages, with a translation for English readers. */
export function Disclaimer() {
    const { locale, t } = useText();

    return (
        <p className="mt-6 border-t border-line pt-4 text-sm text-soft">
            <span lang="bn">এটি সিদ্ধান্ত সহায়ক বিশ্লেষণ। চূড়ান্ত যোগ্যতা নির্ধারণ করে ক্রয়কারী প্রতিষ্ঠান।</span>
            {locale === 'en' && <span className="block">{t('disclaimer.translation')}</span>}
        </p>
    );
}
