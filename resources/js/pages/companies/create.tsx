import { Head, useForm } from '@inertiajs/react';
import { Check, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { FieldRow } from '@/components/form';
import { Button, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Named } from '@/types';

interface Props {
    first: boolean;
    workTypes: Named[];
    districts: Named[];
}

/** Three answers, then the first matches. Everything else can wait for the profile page. */
export default function CreateCompany({ first, workTypes, districts }: Props) {
    const { t, named, num } = useText();
    const [find, setFind] = useState('');
    const form = useForm<{ name: string; work_types: string[]; districts: string[] }>({ name: '', work_types: [], districts: [] });
    const { data, errors } = form;
    const text = find.trim().toLowerCase();
    const shown = districts.filter((item) => `${item.name_bn} ${item.name_en}`.toLowerCase().includes(text));

    const send = (event: FormEvent) => {
        event.preventDefault();
        form.post(to('/companies'));
    };
    const choices = (field: 'work_types' | 'districts', list: Named[]) => (
        <div className="flex flex-wrap gap-2">
            {list.map((item) => (
                <label
                    key={item.code}
                    className="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full border border-edge bg-sheet px-4 font-medium transition-colors has-checked:border-teal has-checked:bg-teal has-checked:text-on-teal has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-teal"
                >
                    <input
                        type="checkbox"
                        className="sr-only"
                        checked={data[field].includes(item.code)}
                        onChange={(event) =>
                            form.setData(
                                field,
                                event.target.checked ? [...data[field], item.code] : data[field].filter((code) => code !== item.code),
                            )
                        }
                    />
                    {data[field].includes(item.code) && <Check className="size-4" aria-hidden />}
                    {named(item)}
                </label>
            ))}
        </div>
    );
    const step = (n: number, title: string, error?: string) => (
        <legend className="mb-3 flex w-full items-center gap-3 font-display text-lg font-semibold">
            <span className="grid size-8 shrink-0 place-items-center rounded-full bg-teal text-base text-on-teal">{num(n)}</span>
            <span>
                {title}
                {error && <span className="block font-sans text-sm font-medium text-stop">{error}</span>}
            </span>
        </legend>
    );

    return (
        <>
            <Head title={t(first ? 'company.start' : 'company.new')} />
            <Title note={t('company.start_note')}>{t(first ? 'company.start' : 'company.new')}</Title>
            <form onSubmit={send} className="grid gap-8" noValidate>
                <fieldset>
                    {step(1, t('company.name'))}
                    <FieldRow
                        field={{ name: 'name', label: t('company.name_hint'), autoComplete: 'organization' }}
                        value={data.name}
                        error={errors.name}
                        onChange={(value) => form.setData('name', value)}
                    />
                </fieldset>
                <fieldset>
                    {step(2, t('company.works'), errors.work_types)}
                    {choices('work_types', workTypes)}
                </fieldset>
                <fieldset>
                    {step(3, t('company.where'), errors.districts)}
                    <div className="mb-3 flex flex-wrap items-center gap-3">
                        <span className="relative min-w-0 flex-1">
                            <Search className="pointer-events-none absolute top-3.5 left-3.5 size-5 text-soft" aria-hidden />
                            <input
                                type="search"
                                className="field pl-11"
                                aria-label={t('company.find_district')}
                                placeholder={t('company.find_district')}
                                value={find}
                                onChange={(event) => setFind(event.target.value)}
                            />
                        </span>
                        <Button
                            look="plain"
                            onClick={() =>
                                form.setData(
                                    'districts',
                                    data.districts.length === districts.length ? [] : districts.map((item) => item.code),
                                )
                            }
                        >
                            {t(data.districts.length === districts.length ? 'company.none' : 'company.all')}
                        </Button>
                    </div>
                    <div className="max-h-72 overflow-y-auto rounded-xl border border-line p-3">{choices('districts', shown)}</div>
                    <p className="mt-2 text-sm text-soft" aria-live="polite">
                        {t('company.chosen', { n: data.districts.length })}
                    </p>
                </fieldset>
                <Button type="submit" disabled={form.processing} className="min-h-13 text-lg">
                    {form.processing ? t('company.matching') : t('company.see')}
                </Button>
            </form>
        </>
    );
}
