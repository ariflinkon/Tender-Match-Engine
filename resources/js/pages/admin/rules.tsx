import { Head, router, useHttp } from '@inertiajs/react';
import { X } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Form } from '@/components/form';
import { Button, Notice, Section, Table, Tag, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Named } from '@/types';

type Weights = Record<string, number>;
interface Props {
    active: { id: number; weights: Weights; note: string };
    versions: { id: number; note: string; active: boolean; created_at: string; weights: Weights }[];
    types: (Named & { phrases: { id: number; phrase: string; negative: boolean }[] })[];
    aliases: { alias: string; district_code: string }[];
    districts: Named[];
    unknown: string[];
    templates: { id: number; code: string; active_version: number; versions: { version: number; definition: object; at: string }[] }[];
}

export default function Rules({ active, versions, types, districts, unknown, aliases, templates }: Props) {
    const { t, num, label, named, time } = useText();
    const typeOptions = types.map((type) => ({ value: type.code, label: named(type) }));

    return (
        <>
            <Head title={t('admin.rules')} />
            <Title note={t('admin.rules_note', { version: active.id })}>{t('admin.rules')}</Title>
            <Section title={t('admin.weights')} note={t('admin.weights_note')}>
                <WeightForm key={active.id} weights={active.weights} />
            </Section>
            <Section title={t('admin.phrases')} note={t('admin.phrases_note')}>
                <Preview />
                <div className="sheet mt-5 divide-y divide-line">
                    {types.map((type) => (
                        <details key={type.code}>
                            <summary className="min-h-12 cursor-pointer px-4 py-3 font-semibold">
                                {named(type)} <span className="font-normal text-soft">({num(type.phrases.length)})</span>
                            </summary>
                            <ul className="flex flex-wrap gap-2 px-4 pb-4">
                                {type.phrases.map((phrase) => (
                                    <li
                                        key={phrase.id}
                                        className={`inline-flex items-center rounded pl-2 ${phrase.negative ? 'bg-stop-wash text-stop' : 'bg-sunk'}`}
                                    >
                                        {phrase.negative && '− '}
                                        {phrase.phrase}
                                        <button
                                            type="button"
                                            className="inline-flex size-9 items-center justify-center"
                                            aria-label={t('common.remove_named', { name: phrase.phrase })}
                                            onClick={() =>
                                                router.delete(to(`/admin/rules/phrases/${phrase.id}`), {
                                                    preserveScroll: true,
                                                    preserveState: true,
                                                })
                                            }
                                        >
                                            <X className="size-4" aria-hidden />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        </details>
                    ))}
                </div>
                <div className="sheet mt-5 max-w-xl p-5">
                    <Form
                        reset
                        action="/admin/rules/phrases"
                        submit={t('admin.add_phrase')}
                        fields={[
                            { name: 'work_type_code', label: t('filter.work_type'), type: 'select', options: typeOptions },
                            { name: 'phrase', label: t('admin.phrase') },
                            { name: 'negative', label: t('admin.negative'), type: 'check' },
                        ]}
                    />
                </div>
            </Section>
            <Section title={t('admin.versions')}>
                <Table
                    head={['#', t('admin.at'), t('admin.note'), '']}
                    rows={versions.map((version) => [
                        num(version.id),
                        time(version.created_at),
                        version.note,
                        version.active ? (
                            <Tag key="on" tone="good">
                                {t('admin.active')}
                            </Tag>
                        ) : (
                            <Button
                                key="back"
                                look="quiet"
                                onClick={() => router.post(to(`/admin/rules/versions/${version.id}/restore`), {}, { preserveScroll: true })}
                            >
                                {t('admin.restore')}
                            </Button>
                        ),
                    ])}
                />
            </Section>
            <Section
                title={t('admin.aliases')}
                note={
                    unknown.length > 0
                        ? t('admin.unknown_districts', { list: unknown.join(', ') })
                        : t('admin.aliases_count', { n: aliases.length })
                }
            >
                <div className="sheet max-w-xl p-5">
                    <Form
                        reset
                        action="/admin/rules/aliases"
                        fields={[
                            { name: 'alias', label: t('admin.alias') },
                            {
                                name: 'district_code',
                                label: t('filter.district'),
                                type: 'select',
                                options: districts.map((item) => ({ value: item.code, label: named(item) })),
                            },
                        ]}
                    />
                </div>
            </Section>
            <Section title={t('admin.templates')} note={t('admin.templates_note')}>
                <div className="sheet divide-y divide-line">
                    {templates.map((template) => (
                        <details key={template.id}>
                            <summary className="min-h-12 cursor-pointer px-4 py-3 font-semibold">
                                {template.code} · {label('std', template.code)}{' '}
                                <span className="font-normal text-soft">v{num(template.active_version)}</span>
                            </summary>
                            <div className="px-4 pb-5">
                                <TemplateEditor key={template.active_version} template={template} />
                            </div>
                        </details>
                    ))}
                </div>
            </Section>
        </>
    );
}

function WeightForm({ weights }: { weights: Weights }) {
    const { t, label } = useText();
    const [values, setValues] = useState<Record<string, string>>(
        Object.fromEntries(Object.entries(weights).map(([key, value]) => [key, String(value)])),
    );
    const total = Object.values(values).reduce((sum, value) => sum + (Number(value) || 0), 0);

    return (
        <div className="sheet p-5">
            <div className="mb-4 grid gap-4 sm:grid-cols-5">
                {Object.keys(values).map((key) => (
                    <label key={key} className="grid content-between gap-1">
                        <span className="font-medium">{label('factor', key)}</span>
                        <input
                            className="field"
                            type="number"
                            min={0}
                            max={100}
                            value={values[key]}
                            onChange={(event) => setValues({ ...values, [key]: event.target.value })}
                        />
                    </label>
                ))}
            </div>
            <p className={`mb-4 ${total === 100 ? 'text-good' : 'text-gap'}`}>{t('admin.total', { n: total })}</p>
            <Form
                key={JSON.stringify(values)}
                action="/admin/rules/weights"
                values={{ weights: values }}
                fields={[{ name: 'note', label: t('admin.note') }]}
            />
        </div>
    );
}

function Preview() {
    const { t, label } = useText();
    const [title, setTitle] = useState('');
    const [result, setResult] = useState<Record<string, string> | null>(null);
    const http = useHttp<Record<string, any>, any>({});
    const run = (event: FormEvent) => {
        event.preventDefault();
        http.transform(() => ({ title }));
        void http.post(to('/admin/rules/preview'), { onSuccess: (data) => setResult(data) });
    };

    return (
        <form onSubmit={run} className="max-w-2xl">
            <label className="grid gap-1">
                <span className="font-medium">{t('admin.try_title')}</span>
                <span className="flex gap-2">
                    <input className="field" value={title} onChange={(event) => setTitle(event.target.value)} required />
                    <Button type="submit" look="plain">
                        {t('admin.try')}
                    </Button>
                </span>
            </label>
            {result && (
                <Notice className="mt-3" tone="dull">
                    {Object.entries(result)
                        .map(([type, phrase]) => `${label('work', type)} (${phrase})`)
                        .join(', ') || t('admin.unclassified')}
                </Notice>
            )}
        </form>
    );
}

function TemplateEditor({ template }: { template: Props['templates'][number] }) {
    const { t, label, time, num } = useText();
    const current = template.versions.find((version) => version.version === template.active_version);
    const [text, setText] = useState(JSON.stringify(current?.definition ?? {}, null, 2));
    const [sample, setSample] = useState('');
    const [result, setResult] = useState<{ key: string; clause: string; value: string | null; confidence: string }[] | null>(null);
    const http = useHttp<Record<string, any>, any>({});
    const errors = Object.values(http.errors) as string[];

    return (
        <div className="grid gap-4">
            <label className="grid gap-1">
                <span className="font-medium">{t('admin.definition')}</span>
                <textarea
                    className="field font-mono text-sm"
                    rows={14}
                    spellCheck={false}
                    value={text}
                    onChange={(event) => setText(event.target.value)}
                />
            </label>
            <label className="grid gap-1">
                <span className="font-medium">{t('admin.sample')}</span>
                <textarea className="field" rows={5} value={sample} onChange={(event) => setSample(event.target.value)} />
            </label>
            <div className="flex flex-wrap gap-2">
                <Button
                    look="plain"
                    disabled={sample === ''}
                    onClick={() => {
                        http.transform(() => ({ text: sample, definition: text }));
                        void http.post(to('/admin/rules/templates/test'), { onSuccess: (data) => setResult(data) });
                    }}
                >
                    {t('admin.try')}
                </Button>
                <Button
                    onClick={() =>
                        router.post(
                            to(`/admin/rules/templates/${template.id}`),
                            { definition: text },
                            { preserveScroll: true, preserveState: 'errors' },
                        )
                    }
                >
                    {t('admin.save_version')}
                </Button>
            </div>
            {errors.length > 0 && <Notice tone="stop">{errors[0]}</Notice>}
            {result && (
                <Table
                    head={[t('tender.field'), t('admin.clause'), t('analysis.value')]}
                    rows={result.map((row) => [label('need', row.key), row.clause, row.value ?? t('analysis.not_found')])}
                />
            )}
            <Table
                head={['v', t('admin.at'), '']}
                rows={template.versions.map((version) => [
                    num(version.version),
                    time(version.at),
                    version.version === template.active_version ? (
                        <Tag key="on" tone="good">
                            {t('admin.active')}
                        </Tag>
                    ) : (
                        <Button
                            key="use"
                            look="quiet"
                            onClick={() =>
                                router.post(
                                    to(`/admin/rules/templates/${template.id}/activate`),
                                    { version: version.version },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {t('admin.restore')}
                        </Button>
                    ),
                ])}
            />
        </div>
    );
}
