import { Head, router, usePage } from '@inertiajs/react';
import { Search, SlidersHorizontal, X } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { type Field, FieldRow, Form } from '@/components/form';
import { TenderList } from '@/components/tender';
import { Button, ButtonLink, Dialog, Empty, Notice, Pages, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Named, Page, Shared, TenderRow } from '@/types';

type Filters = Record<string, string>;
interface Props {
    rows: Page<TenderRow>;
    filters: Filters;
    saved: { id: number; name: string; filters: Filters }[];
    districts: Named[];
    workTypes: Named[];
}

const SCOPES = ['matched', 'tracked', 'all', 'closed'] as const;

export default function Tenders({ rows, filters, saved, districts, workTypes }: Props) {
    const { t, label, named, ago } = useText();
    const { freshness } = usePage<Shared>().props;
    const [values, setValues] = useState<Filters>(filters);
    const [open, setOpen] = useState(false);
    const [saving, setSaving] = useState(false);
    const active = Object.keys(filters).filter((key) => !['scope', 'q', 'sort'].includes(key));

    const go = (next: Filters) => {
        const query = Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '' && value !== null));
        router.get(to('/tenders'), query, { preserveState: 'errors' });
    };
    const search = (event: FormEvent) => {
        event.preventDefault();
        go(values);
    };
    const options = (group: string, codes: string[]) => codes.map((value) => ({ value, label: label(group, value) }));
    const fields: Field[] = [
        ...(filters.scope === 'matched' || filters.scope === undefined
            ? []
            : [
                  {
                      name: 'nature',
                      label: t('fact.nature'),
                      type: 'select' as const,
                      options: options('nature', ['Works', 'Goods', 'Services']),
                  },
              ]),
        {
            name: 'work_type',
            label: t('filter.work_type'),
            type: 'select',
            options: workTypes.map((item) => ({ value: item.code, label: named(item) })),
        },
        {
            name: 'district',
            label: t('filter.district'),
            type: 'select',
            options: districts.map((item) => ({ value: item.code, label: named(item) })),
        },
        {
            name: 'method',
            label: t('filter.method'),
            type: 'select',
            options: options('method', ['OTM', 'LTM', 'OSTETM', 'RFQ', 'RFQU', 'RFQL']),
        },
        {
            name: 'verdict',
            label: t('filter.verdict'),
            type: 'select',
            options: options('verdict', ['LIKELY', 'GAP_LIKELY', 'NEEDS_DOC', 'BLOCKED']),
        },
        { name: 'days', label: t('filter.days'), type: 'number' },
        { name: 'min', label: t('filter.min'), type: 'money' },
        { name: 'max', label: t('filter.max'), type: 'money' },
        { name: 'sort', label: t('filter.sort'), type: 'select', options: options('sort', ['score', 'closing', 'newest']) },
    ];

    return (
        <>
            <Head title={t('nav.tenders')} />
            <Title note={freshness?.checked_at ? t('data.checked', { ago: ago(freshness.checked_at) }) : t('data.never')}>
                {t('nav.tenders')}
            </Title>
            {freshness?.stale && (
                <Notice tone="gap" className="mb-5">
                    {t('data.stale')}
                </Notice>
            )}
            <nav className="mb-4 flex gap-1 overflow-x-auto rounded-2xl bg-sunk p-1.5" aria-label={t('filter.scope')}>
                {SCOPES.map((scope) => (
                    <button
                        key={scope}
                        type="button"
                        aria-current={filters.scope === scope ? 'page' : undefined}
                        onClick={() => go({ ...filters, scope, sort: '' })}
                        className="min-h-11 flex-1 rounded-xl px-4 font-medium whitespace-nowrap text-soft hover:text-ink aria-[current=page]:bg-sheet aria-[current=page]:text-ink aria-[current=page]:shadow-sm"
                    >
                        {t(`scope.${scope}`)}
                    </button>
                ))}
            </nav>
            <form onSubmit={search} role="search" className="mb-4 flex gap-2">
                <input
                    className="field"
                    type="search"
                    aria-label={t('filter.search')}
                    placeholder={t('filter.search')}
                    value={values.q ?? ''}
                    onChange={(event) => setValues({ ...values, q: event.target.value })}
                />
                <Button type="submit" aria-label={t('filter.find')}>
                    <Search className="size-5" aria-hidden />
                </Button>
                <Button look="plain" onClick={() => setOpen(true)}>
                    <SlidersHorizontal className="size-5" aria-hidden />
                    <span className="max-sm:sr-only">{t('filter.title')}</span>
                    {active.length > 0 && <span>({t('common.number', { n: active.length })})</span>}
                </Button>
            </form>
            {(saved.length > 0 || active.length > 0) && (
                <div className="mb-4 flex flex-wrap items-center gap-2">
                    {saved.map((item) => (
                        <span key={item.id} className="inline-flex items-center rounded-md border border-edge bg-sheet">
                            <button type="button" className="min-h-10 px-3 text-sm font-medium" onClick={() => go(item.filters)}>
                                {item.name}
                            </button>
                            <button
                                type="button"
                                className="min-h-10 px-2"
                                aria-label={t('filter.forget', { name: item.name })}
                                onClick={() => router.delete(to(`/filters/${item.id}`), { preserveScroll: true })}
                            >
                                <X className="size-4" aria-hidden />
                            </button>
                        </span>
                    ))}
                    {active.length > 0 && (
                        <>
                            <Button look="quiet" onClick={() => setSaving(true)}>
                                {t('filter.save')}
                            </Button>
                            <Button look="quiet" onClick={() => go({ scope: filters.scope })}>
                                {t('filter.clear')}
                            </Button>
                        </>
                    )}
                </div>
            )}
            {rows.data.length > 0 ? (
                <>
                    <p className="mb-2 text-soft">{t('filter.found', { n: rows.total })}</p>
                    <TenderList rows={rows.data} />
                    <Pages page={rows} />
                </>
            ) : (
                <Empty
                    title={t('filter.none')}
                    action={
                        active.length > 0 || filters.q ? (
                            <Button onClick={() => go({ scope: filters.scope })}>{t('filter.clear')}</Button>
                        ) : (
                            filters.scope !== 'all' && <ButtonLink href={to('/tenders?scope=all')}>{t('dashboard.browse')}</ButtonLink>
                        )
                    }
                >
                    {t('filter.none_note')}
                </Empty>
            )}

            <Dialog title={t('filter.title')} open={open} onClose={() => setOpen(false)}>
                <form onSubmit={search} className="grid gap-4 sm:grid-cols-2">
                    {fields.map((field) => (
                        <FieldRow
                            key={field.name}
                            field={{ ...field, optional: true }}
                            value={values[field.name]}
                            onChange={(value) => setValues({ ...values, [field.name]: String(value) })}
                        />
                    ))}
                    <div className="sm:col-span-2">
                        <Button type="submit">{t('filter.show')}</Button>
                    </div>
                </form>
            </Dialog>
            <Dialog title={t('filter.save')} open={saving} onClose={() => setSaving(false)}>
                <Form
                    action="/filters"
                    values={{ filters }}
                    fields={[{ name: 'name', label: t('filter.name') }]}
                    onDone={() => setSaving(false)}
                />
            </Dialog>
        </>
    );
}
