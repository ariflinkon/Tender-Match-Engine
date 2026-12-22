import { CircleAlert, CircleCheck, CircleDashed, CircleHelp } from 'lucide-react';
import { useText } from '@/lib/i18n';
import { taka } from '@/lib/money';

interface Props {
    label: string;
    /** Lower end of what is needed. */
    min: string | null;
    /** Upper end, when the need is only a predicted range. */
    max?: string | null;
    have: string | null;
    short: string | null;
    status: 'good' | 'between' | 'gap' | 'unknown';
    unit?: 'money' | 'years' | 'count';
    note?: string;
    small?: boolean;
}

const icons = { good: CircleCheck, between: CircleDashed, gap: CircleAlert, unknown: CircleHelp };
const colours = { good: 'text-good', between: 'text-ink', gap: 'text-gap', unknown: 'text-soft' };

/**
 * The signature of the product: a bar filled to what the company has, a mark at what is needed, and the shortfall hatched between them.
 */
export function GapBar({ label, min, max, have, short, status, unit = 'money', note, small }: Props) {
    const text = useText();
    const show = (value: string): string =>
        unit === 'money' ? text.short(value) : text.t(unit === 'years' ? 'gap.years' : 'gap.count', { n: String(taka(value)) });
    const top = [min, max, have].reduce((most, value) => (value && taka(value) > most ? taka(value) : most), 1n);
    const at = (value: string): number => Math.min(100, Math.max(0, Number((taka(value) * 1000n) / top) / 11.5));
    const Icon = icons[status];
    const need = min === null ? null : max && max !== min ? `${show(min)} – ${show(max)}` : show(min);
    const summary = [
        need && `${text.t('gap.need')} ${need}`,
        have === null ? text.t('gap.have_unknown') : `${text.t('gap.have')} ${show(have)}`,
        short && text.t('gap.short', { amount: show(short) }),
    ]
        .filter(Boolean)
        .join(', ');

    return (
        <figure className={small ? '' : 'py-1'}>
            <figcaption className="mb-1.5 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5">
                <span className={`inline-flex items-center gap-1.5 font-semibold ${small ? 'text-sm' : ''}`}>
                    <Icon className={`size-4 shrink-0 self-center ${colours[status]}`} aria-hidden />
                    {label}
                </span>
                <span className={`font-semibold ${colours[status]} ${small ? 'text-sm' : ''}`}>
                    {short ? text.t('gap.short', { amount: show(short) }) : text.t(`gap.state_${status}`)}
                </span>
            </figcaption>
            <div
                role="img"
                aria-label={`${label}: ${summary}`}
                className={`relative ${small ? 'h-2.5' : 'h-5'} rounded-sm border border-edge bg-sheet`}
            >
                {have !== null && <div className="absolute inset-y-0 left-0 bg-gecko" style={{ width: `${at(have)}%` }} />}
                {short && min && have !== null && (
                    <div
                        className="hatch absolute inset-y-0 bg-gap-wash"
                        style={{ left: `${at(have)}%`, width: `${at(min) - at(have)}%` }}
                    />
                )}
                {min && max && max !== min && (
                    <div
                        className="absolute -inset-y-1 border-x-2 border-ink bg-ink/10"
                        style={{ left: `${at(min)}%`, width: `${at(max) - at(min)}%` }}
                    />
                )}
                {min && (!max || max === min) && (
                    <div className="absolute -inset-y-1 w-0.5 bg-ink" style={{ left: `calc(${at(min)}% - 1px)` }} />
                )}
            </div>
            {!small && (
                <p className="mt-1.5 flex flex-wrap justify-between gap-x-4 text-sm text-soft">
                    <span>{have === null ? text.t('gap.have_unknown') : `${text.t('gap.have')}: ${show(have)}`}</span>
                    {need && (
                        <span>
                            {text.t('gap.need')}: {need}
                        </span>
                    )}
                </p>
            )}
            {note && <p className="text-sm text-soft">{note}</p>}
        </figure>
    );
}
