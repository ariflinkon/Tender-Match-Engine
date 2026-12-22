import { Check, Minus } from 'lucide-react';
import { type Key, useText } from '@/lib/i18n';

const COUNTED = ['companies', 'users', 'analyses'];

/** What a plan holds. Counted limits first, then what is on or off. */
export function PlanFeatures({ features }: { features: Record<string, number | null> }) {
    const { t } = useText();

    return (
        <ul className="grid gap-1.5">
            {COUNTED.map((key) => (
                <li key={key} className="flex gap-2">
                    <Check className="mt-1 size-4 shrink-0 text-good" aria-hidden />
                    {features[key] === null ? t(`feature.${key}_all` as Key) : t(`feature.${key}` as Key, { n: features[key] ?? 0 })}
                </li>
            ))}
            {Object.keys(features)
                .filter((key) => !COUNTED.includes(key))
                .map((key) => {
                    const on = features[key] !== 0;
                    const Icon = on ? Check : Minus;

                    return (
                        <li key={key} className={`flex gap-2 ${on ? '' : 'text-soft'}`}>
                            <Icon className={`mt-1 size-4 shrink-0 ${on ? 'text-good' : ''}`} aria-hidden />
                            {t(`feature.${key}` as Key)}
                            {!on && <span className="sr-only">: {t('common.no')}</span>}
                        </li>
                    );
                })}
        </ul>
    );
}
