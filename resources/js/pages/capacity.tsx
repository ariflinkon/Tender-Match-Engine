import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { FieldRow } from '@/components/form';
import { GapBar } from '@/components/gap-bar';
import { Disclaimer } from '@/components/tender';
import { Facts, Section, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { capacity, forInput, parseMoney, taka } from '@/lib/money';
import { to } from '@/lib/path';

/** Works out tender capacity in the browser with the same formula as the server. */
export default function Capacity({
    bestYear,
    commitments,
}: {
    bestYear: string | null;
    commitments: { remaining: string; months_left: number }[];
}) {
    const { t, money } = useText();
    const [values, setValues] = useState({ best: forInput(bestYear), months: '12', need: '' });
    const best = parseMoney(values.best);
    const need = parseMoney(values.need);
    const months = Math.max(1, Math.min(120, Number(values.months) || 12));
    const work = commitments.map((item) => ({ remaining: taka(item.remaining), months_left: item.months_left }));
    const result = best ? capacity(taka(best), months, work) : null;
    const set = (name: string) => (value: string) => setValues({ ...values, [name]: value });

    return (
        <>
            <Head title={t('nav.capacity')} />
            <Title note={t('capacity.note')}>{t('nav.capacity')}</Title>
            <div className="mb-8 grid gap-4 sm:grid-cols-3">
                <FieldRow
                    field={{ name: 'best', label: t('capacity.best'), type: 'money', hint: t('capacity.best_hint') }}
                    value={values.best}
                    onChange={set('best')}
                />
                <FieldRow
                    field={{ name: 'months', label: t('capacity.months'), type: 'number' }}
                    value={values.months}
                    onChange={set('months')}
                />
                <FieldRow
                    field={{ name: 'need', label: t('capacity.need'), type: 'money', optional: true }}
                    value={values.need}
                    onChange={set('need')}
                />
            </div>
            <Section title={t('capacity.result')}>
                {result === null ? (
                    <p className="text-soft">{t('capacity.enter')}</p>
                ) : (
                    <>
                        <p className="mb-4 font-display text-3xl font-bold">{money(result)}</p>
                        {need && (
                            <div className="mb-6">
                                <GapBar
                                    label={t('need.capacity')}
                                    min={need}
                                    have={String(result < 0n ? 0n : result)}
                                    short={taka(need) > result ? String(taka(need) - (result < 0n ? 0n : result)) : null}
                                    status={taka(need) > result ? 'gap' : 'good'}
                                />
                            </div>
                        )}
                        <Facts
                            rows={[
                                [t('capacity.a'), best && money(best)],
                                [t('capacity.n'), t('common.months', { n: Math.max(12, months) })],
                                [
                                    t('capacity.b'),
                                    money(
                                        work.reduce(
                                            (sum, item) =>
                                                sum +
                                                (item.months_left <= Math.max(12, months)
                                                    ? item.remaining
                                                    : (item.remaining * BigInt(Math.max(12, months))) / BigInt(item.months_left)),
                                            0n,
                                        ),
                                    ),
                                ],
                            ]}
                        />
                        <p className="mt-3 text-soft">{t('capacity.formula')}</p>
                    </>
                )}
            </Section>
            <p>
                <Link className="link" href={to('/profile#commitments')}>
                    {t('capacity.edit_work')}
                </Link>
            </p>
            <Disclaimer />
        </>
    );
}
