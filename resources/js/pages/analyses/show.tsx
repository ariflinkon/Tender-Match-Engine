import { Head, Link, useForm, useHttp, usePage } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { FieldRow, MoneyEcho } from '@/components/form';
import { GapBar } from '@/components/gap-bar';
import { Disclaimer, VerdictTag } from '@/components/tender';
import { Button, ButtonLink, Notice, Section, Tag, Title } from '@/components/ui';
import { type Key, useText } from '@/lib/i18n';
import { forInput, taka } from '@/lib/money';
import { to } from '@/lib/path';
import { MONEY, type ResultCheck, ResultLine, YES_NO } from '@/components/result';
import type { Shared, TenderRow, Verdict } from '@/types';

interface Requirement {
    id: number;
    key: string;
    clause: string | null;
    value: string | null;
    excerpt: string | null;
    page: number | null;
    confidence: string;
    confirmed: boolean;
    not_stated: boolean;
}
interface Props {
    analysis: {
        id: number;
        document_type: string;
        method: string;
        status: string;
        verdict: Verdict | null;
        answers: { table?: Record<string, boolean>; jv?: { allowed: boolean; lead: string; other: string } };
        result: { checks: ResultCheck[] } | null;
        at: string;
        requirements: Requirement[];
    };
    tender: TenderRow;
    jv: { enabled: boolean; refusal: string | null; partners: { id: number; name: string }[] };
    canExport: boolean;
}
type Answer = { value: string; confirmed: boolean; not_stated: boolean };

export default function Analysis({ analysis, tender, jv, canExport }: Props) {
    const { t, label, date } = useText();
    const { company } = usePage<Shared>().props;
    const locked = company?.readOnly ?? false;
    const form = useForm<{
        values: Record<string, Answer>;
        table: Record<string, boolean | null>;
        jv: { allowed: boolean; lead: string; other: string };
    }>({
        values: Object.fromEntries(
            analysis.requirements.map((row) => [
                row.id,
                {
                    value: MONEY.includes(row.key) ? forInput(row.value) : (row.value ?? ''),
                    confirmed: row.confirmed,
                    not_stated: row.not_stated,
                },
            ]),
        ),
        table: Object.fromEntries(YES_NO.map((key) => [key, analysis.answers.table?.[key] ?? null])),
        jv: {
            allowed: analysis.answers.jv?.allowed ?? false,
            lead: analysis.answers.jv?.lead ?? '40',
            other: analysis.answers.jv?.other ?? '25',
        },
    });
    const set = (id: number, change: Partial<Answer>) =>
        form.setData('values', { ...form.data.values, [id]: { ...form.data.values[id], ...change } });
    const confirmed = analysis.requirements.filter((row) => form.data.values[row.id].confirmed).length;

    function save(event: FormEvent) {
        event.preventDefault();
        form.put(to(`/analyses/${analysis.id}`), { onSuccess: () => document.getElementById('result')?.scrollIntoView() });
    }

    return (
        <>
            <Head title={t('analysis.title')} />
            <Title
                note={
                    <Link className="link" href={to(`/tenders/${tender.id}`)}>
                        {tender.title}
                    </Link>
                }
                actions={
                    analysis.verdict &&
                    canExport && (
                        <ButtonLink look="plain" href={to(`/analyses/${analysis.id}/report`)}>
                            {t('analysis.report')}
                        </ButtonLink>
                    )
                }
            >
                {t('analysis.title')}
            </Title>

            {analysis.verdict && analysis.result && (
                <Section id="result" title={t('analysis.result')}>
                    <div className="sheet p-4 sm:p-6">
                        <VerdictTag verdict={analysis.verdict} />
                        <p className="mt-3 text-lg">{label('verdict_note', analysis.verdict)}</p>
                        <ul className="mt-3 divide-y divide-line">
                            {analysis.result.checks.map((check) => (
                                <ResultLine key={check.key} check={check} />
                            ))}
                        </ul>
                        <Disclaimer />
                    </div>
                </Section>
            )}

            <Section title={t('analysis.confirm')} note={t('analysis.confirm_note')}>
                <p className="mb-3 flex flex-wrap gap-2">
                    <Tag>{analysis.document_type}</Tag>
                    <Tag>{label('read_by', analysis.method)}</Tag>
                    <Tag>{date(analysis.at)}</Tag>
                    <Tag tone={confirmed === analysis.requirements.length ? 'good' : 'gap'}>
                        {t('analysis.confirmed_count', { done: confirmed, total: analysis.requirements.length })}
                    </Tag>
                </p>
                <form onSubmit={save}>
                    <fieldset disabled={locked} className="sheet divide-y divide-line">
                        {analysis.requirements.map((row) => {
                            const answer = form.data.values[row.id];
                            const list = YES_NO.includes(row.key);
                            const error = (form.errors as Record<string, string>)[`values.${row.id}.value`];

                            return (
                                <div key={row.id} className="grid gap-x-8 gap-y-3 p-4 md:grid-cols-2">
                                    <div>
                                        <h3 className="text-lg">{label('need', row.key)}</h3>
                                        <p className="text-sm text-soft">
                                            {[
                                                row.clause,
                                                row.page && t('analysis.page', { n: row.page }),
                                                row.value && label('sure', row.confidence),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                        {row.excerpt ? (
                                            <blockquote className="mt-2 max-h-40 overflow-y-auto border-l-2 border-gecko pl-3 text-sm wrap-anywhere">
                                                {row.excerpt}
                                            </blockquote>
                                        ) : (
                                            analysis.method !== 'manual' && (
                                                <p className="mt-2 text-sm text-gap">{t('analysis.not_found')}</p>
                                            )
                                        )}
                                    </div>
                                    <div className="grid content-start gap-2">
                                        <label className="grid gap-1">
                                            <span className="font-medium">{t(list ? 'analysis.wanted' : 'analysis.value')}</span>
                                            {list ? (
                                                <textarea
                                                    className="field"
                                                    rows={3}
                                                    value={answer.value}
                                                    disabled={answer.not_stated}
                                                    onChange={(event) => set(row.id, { value: event.target.value, confirmed: false })}
                                                />
                                            ) : (
                                                <input
                                                    className="field"
                                                    value={answer.value}
                                                    disabled={answer.not_stated}
                                                    aria-invalid={!!error}
                                                    onChange={(event) => set(row.id, { value: event.target.value, confirmed: false })}
                                                />
                                            )}
                                        </label>
                                        {MONEY.includes(row.key) && !answer.not_stated && <MoneyEcho value={answer.value} />}
                                        {error && <p className="text-sm font-medium text-stop">{error}</p>}
                                        {list && !answer.not_stated && (
                                            <FieldRow
                                                field={{ name: row.key, label: label('have_question', row.key), type: 'yesno' }}
                                                value={form.data.table[row.key]}
                                                onChange={(value) => form.setData('table', { ...form.data.table, [row.key]: value })}
                                            />
                                        )}
                                        <div className="flex flex-wrap gap-x-6">
                                            <label className="flex min-h-11 cursor-pointer items-center gap-2">
                                                <input
                                                    type="checkbox"
                                                    className="size-5 accent-teal"
                                                    checked={answer.not_stated}
                                                    onChange={(event) => set(row.id, { not_stated: event.target.checked })}
                                                />
                                                {t('common.not_stated')}
                                            </label>
                                            <label className="flex min-h-11 cursor-pointer items-center gap-2 font-semibold">
                                                <input
                                                    type="checkbox"
                                                    className="size-5 accent-teal"
                                                    checked={answer.confirmed}
                                                    onChange={(event) => set(row.id, { confirmed: event.target.checked })}
                                                />
                                                {t('analysis.i_checked')}
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                        <div className="grid gap-4 p-4 sm:grid-cols-3">
                            <FieldRow
                                field={{ name: 'jv', label: t('analysis.jv_allowed'), type: 'yesno' }}
                                value={form.data.jv.allowed}
                                onChange={(allowed) => form.setData('jv', { ...form.data.jv, allowed })}
                            />
                            {form.data.jv.allowed && (
                                <>
                                    <FieldRow
                                        field={{ name: 'lead', label: t('analysis.jv_lead'), type: 'number' }}
                                        value={form.data.jv.lead}
                                        onChange={(lead) => form.setData('jv', { ...form.data.jv, lead })}
                                    />
                                    <FieldRow
                                        field={{ name: 'other', label: t('analysis.jv_other'), type: 'number' }}
                                        value={form.data.jv.other}
                                        onChange={(other) => form.setData('jv', { ...form.data.jv, other })}
                                    />
                                </>
                            )}
                        </div>
                    </fieldset>
                    {form.hasErrors && (
                        <Notice tone="stop" className="mt-4">
                            {t('analysis.fix_errors')}
                        </Notice>
                    )}
                    <div className="mt-4 flex flex-wrap items-center gap-4">
                        <Button type="submit" disabled={locked || form.processing}>
                            {t(form.processing ? 'common.saving' : 'analysis.see_result')}
                        </Button>
                        {confirmed < analysis.requirements.length && <p className="text-soft">{t('analysis.unconfirmed_note')}</p>}
                    </div>
                </form>
            </Section>

            {analysis.verdict && (
                <Section title={t('jv.title')} note={t('jv.note')}>
                    {!jv.enabled ? (
                        <Notice>{t('jv.plan')}</Notice>
                    ) : jv.refusal ? (
                        <Notice tone="gap">{t(`jv.${jv.refusal}` as Key)}</Notice>
                    ) : jv.partners.length === 0 ? (
                        <Notice>
                            {t('jv.no_partners')}{' '}
                            <Link className="link" href={to('/profile#partners')}>
                                {t('jv.add_partner')}
                            </Link>
                        </Notice>
                    ) : (
                        <Simulator id={analysis.id} partners={jv.partners} company={company?.name ?? ''} />
                    )}
                </Section>
            )}
        </>
    );
}

interface Simulation {
    refusal: string | null;
    members?: string[];
    checks?: {
        key: string;
        required: string;
        confirmed: boolean;
        total: string;
        total_ok: boolean;
        ok: boolean;
        partners: { have: string | null; need: string; ok: boolean }[];
    }[];
    problems?: string[];
}

function Simulator({ id, partners, company }: { id: number; partners: { id: number; name: string }[]; company: string }) {
    const { t, label, short, num } = useText();
    const [chosen, setChosen] = useState<string[]>([]);
    const [shares, setShares] = useState<Record<string, string>>({ self: '60' });
    const [result, setResult] = useState<Simulation | null>(null);
    const http = useHttp<{ partners: number[]; shares: string[] }, Simulation>({ partners: [], shares: [] });

    function run(event: FormEvent) {
        event.preventDefault();
        http.transform(() => ({ partners: chosen.map(Number), shares: ['self', ...chosen].map((key) => shares[key] || '0') }));
        void http.post(to(`/analyses/${id}/joint-venture`), { onSuccess: (data) => setResult(data) });
    }

    return (
        <div className="sheet p-4 sm:p-6">
            <form onSubmit={run} className="grid gap-4">
                <FieldRow
                    field={{
                        name: 'partners',
                        label: t('jv.partners'),
                        type: 'many',
                        options: partners.map((partner) => ({ value: String(partner.id), label: partner.name })),
                    }}
                    value={chosen}
                    onChange={(value) => {
                        setChosen(value.slice(0, 4));
                        setResult(null);
                    }}
                />
                {chosen.length > 0 && (
                    <div className="grid gap-4 sm:grid-cols-3">
                        {['self', ...chosen].map((key) => (
                            <FieldRow
                                key={key}
                                field={{
                                    name: key,
                                    label: t('jv.share', {
                                        name:
                                            key === 'self' ? company : (partners.find((partner) => String(partner.id) === key)?.name ?? ''),
                                    }),
                                    type: 'number',
                                }}
                                value={shares[key] ?? ''}
                                onChange={(value) => setShares({ ...shares, [key]: value })}
                            />
                        ))}
                    </div>
                )}
                <div>
                    <Button type="submit" disabled={chosen.length === 0 || http.processing}>
                        {t('jv.run')}
                    </Button>
                </div>
            </form>
            {http.hasErrors && (
                <Notice tone="stop" className="mt-4">
                    {Object.values(http.errors)[0]}
                </Notice>
            )}
            {result?.checks && (
                <div className="mt-6 grid gap-6" aria-live="polite">
                    {result.problems?.map((problem) => (
                        <Notice key={problem} tone="gap">
                            {label('jv_problem', problem)}
                        </Notice>
                    ))}
                    {result.checks.length === 0 && <p className="text-soft">{t('jv.nothing')}</p>}
                    {result.checks.map((check) => (
                        <div key={check.key}>
                            <GapBar
                                label={label('need', check.key)}
                                min={check.required}
                                have={check.total}
                                short={check.total_ok ? null : String(taka(check.required) - taka(check.total))}
                                status={check.ok ? 'good' : 'gap'}
                                note={check.confirmed ? undefined : t('analysis.not_confirmed')}
                            />
                            <ul className="mt-2 text-sm">
                                {check.partners.map((partner, index) => (
                                    <li key={index} className={partner.ok ? '' : 'text-gap'}>
                                        {result.members?.[index]}: {partner.have === null ? t('gap.have_unknown') : short(partner.have)}
                                        {Number(partner.need) > 0 && ` (${t('jv.minimum', { amount: num(short(partner.need)) })})`}{' '}
                                        {!partner.ok && t('jv.below')}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                    <Disclaimer />
                </div>
            )}
        </div>
    );
}
