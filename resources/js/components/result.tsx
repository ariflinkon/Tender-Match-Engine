import { CircleAlert, CircleCheck, CircleHelp } from 'lucide-react';
import { GapBar } from '@/components/gap-bar';
import { useText } from '@/lib/i18n';

export interface ResultCheck {
    key: string;
    clause: string | null;
    need: string | null;
    have: string | null;
    short: string | null;
    status: 'pass' | 'fail' | 'unclear';
    confirmed: boolean;
    source: string;
    fix: string | null;
}

export const YES_NO = ['personnel', 'equipment', 'enlistment', 'documents'];
export const MONEY = ['similar_contract', 'turnover', 'liquid_assets', 'capacity'];

const icons = { pass: CircleCheck, fail: CircleAlert, unclear: CircleHelp };
const colours = { pass: 'text-good', fail: 'text-gap', unclear: 'text-soft' };

/** One line of the final result, with the clause it came from and what can be done about a gap. */
export function ResultLine({ check }: { check: ResultCheck }) {
    const { t, label } = useText();
    const Icon = icons[check.status];
    const note = [check.clause, label('source', check.source), !check.confirmed && t('analysis.not_confirmed')].filter(Boolean).join(' · ');

    return (
        <li className="py-4">
            {YES_NO.includes(check.key) ? (
                <>
                    <p className="flex items-center gap-1.5 font-semibold">
                        <Icon className={`size-4 shrink-0 ${colours[check.status]}`} aria-hidden />
                        {label('need', check.key)}
                        <span className={`ml-auto ${colours[check.status]}`}>{label('answer', check.status)}</span>
                    </p>
                    {check.need && <p className="mt-1 text-sm whitespace-pre-line text-soft">{check.need}</p>}
                    <p className="text-sm text-soft">{note}</p>
                </>
            ) : (
                <GapBar
                    label={label('need', check.key)}
                    min={check.need}
                    have={check.have}
                    short={check.short}
                    status={({ pass: 'good', fail: 'gap', unclear: 'unknown' } as const)[check.status]}
                    unit={MONEY.includes(check.key) ? 'money' : check.key === 'experience_years' ? 'years' : 'count'}
                    note={note}
                />
            )}
            {check.fix && (
                <p className="mt-2 rounded-md bg-gap-wash px-3 py-2">
                    <strong className="font-semibold text-gap">{t('analysis.next')}</strong> {label('fix', check.fix)}
                </p>
            )}
            {check.status === 'fail' && !check.fix && (
                <p className="mt-2 rounded-md bg-stop-wash px-3 py-2 text-stop">{t('analysis.no_fix')}</p>
            )}
        </li>
    );
}
