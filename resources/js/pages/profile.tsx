import { Head, router, usePage } from '@inertiajs/react';
import { Check, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { type Field, Form } from '@/components/form';
import { Button, Dialog, Title } from '@/components/ui';
import { type Key, useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Named, Shared } from '@/types';

type Item = { id: number } & Record<string, any>;
interface Props {
    company_names: { name: string; name_en: string | null };
    profile: Record<string, any> | null;
    items: Record<string, Item[]>;
    completeness: { percent: number; sections: Record<string, boolean> };
    districts: Named[];
    workTypes: Named[];
}

/** Dates come as full timestamps, and date boxes want only the day. */
const forInputs = (values: Record<string, any>): Record<string, any> =>
    Object.fromEntries(
        Object.entries(values).map(([key, value]) => [
            key,
            typeof value === 'string' && /^\d{4}-\d\d-\d\dT/.test(value) ? value.slice(0, 10) : value,
        ]),
    );

export default function Profile({ company_names, profile, items, completeness, districts, workTypes }: Props) {
    const { t, label, named, money, date, num } = useText();
    const page = usePage<Shared>();
    const { company } = page.props;
    const [editing, setEditing] = useState<{ section: string; item: Item | null } | null>(null);
    const values = forInputs({ ...profile, ...company_names });
    const options = (group: string, codes: string[]) => codes.map((value) => ({ value, label: label(group, value) }));
    const types = workTypes.map((item) => ({ value: item.code, label: named(item) }));
    const thisYear = new Date().getFullYear();

    const lists: Record<string, Field[]> = {
        contracts: [
            { name: 'title', label: t('profile.contract_title') },
            { name: 'work_types', label: t('filter.work_type'), type: 'many', options: types },
            { name: 'value', label: t('profile.contract_value'), type: 'money' },
            { name: 'completed_on', label: t('profile.completed_on'), type: 'date' },
            { name: 'started_on', label: t('profile.started_on'), type: 'date', optional: true },
            { name: 'client', label: t('profile.client'), optional: true },
            { name: 'is_public', label: t('profile.is_public'), type: 'yesno', hint: t('profile.is_public_why') },
            { name: 'role', label: t('profile.contract_role'), type: 'select', options: options('contract_role', ['prime', 'jv', 'sub']) },
            { name: 'jv_share', label: t('profile.jv_share'), type: 'number', when: (data) => data.role === 'jv' },
            { name: 'has_certificate', label: t('profile.has_certificate'), type: 'yesno' },
            { name: 'egp_tender_id', label: t('profile.egp_tender_id'), optional: true, inputMode: 'numeric' },
        ],
        turnovers: [
            {
                name: 'financial_year',
                label: t('profile.financial_year'),
                type: 'select',
                options: Array.from({ length: 7 }, (_, index) => `${thisYear - index - 1}-${thisYear - index}`).map((year) => ({
                    value: year,
                    label: num(year),
                })),
            },
            { name: 'public_amount', label: t('profile.public_amount'), type: 'money', hint: t('profile.public_amount_why') },
            { name: 'total_amount', label: t('profile.total_amount'), type: 'money', optional: true },
        ],
        liquidity: [
            {
                name: 'kind',
                label: t('profile.liquidity_kind'),
                type: 'select',
                options: options('liquidity', ['cash', 'working_capital', 'credit_line']),
            },
            { name: 'amount', label: t('profile.amount'), type: 'money' },
            { name: 'bank', label: t('profile.bank'), optional: true },
            { name: 'expires_on', label: t('profile.valid_until'), type: 'date', optional: true },
        ],
        commitments: [
            { name: 'title', label: t('profile.contract_title') },
            { name: 'contract_value', label: t('profile.contract_value'), type: 'money' },
            { name: 'billed', label: t('profile.billed'), type: 'money', optional: true, hint: t('profile.billed_why') },
            { name: 'expected_completion', label: t('profile.expected_completion'), type: 'date' },
        ],
        enlistments: [
            { name: 'organisation', label: t('profile.organisation'), hint: t('profile.organisation_hint') },
            { name: 'class', label: t('profile.class'), optional: true },
            { name: 'category', label: t('profile.category'), optional: true },
            { name: 'valid_until', label: t('profile.valid_until'), type: 'date', optional: true },
        ],
        personnel: [
            { name: 'position', label: t('profile.position') },
            { name: 'quantity', label: t('profile.quantity'), type: 'number' },
            { name: 'total_years', label: t('profile.total_years'), type: 'number' },
            { name: 'similar_years', label: t('profile.similar_years'), type: 'number' },
        ],
        equipment: [
            { name: 'type', label: t('profile.equipment_type') },
            { name: 'quantity', label: t('profile.quantity'), type: 'number' },
            { name: 'ownership', label: t('profile.ownership'), type: 'select', options: options('ownership', ['owned', 'leased']) },
        ],
        partners: [
            { name: 'name', label: t('profile.partner_name') },
            { name: 'average_turnover', label: t('need.turnover'), type: 'money', optional: true },
            { name: 'liquid_assets', label: t('need.liquid_assets'), type: 'money', optional: true },
            { name: 'best_year_value', label: t('capacity.best'), type: 'money', optional: true },
            { name: 'commitments_value', label: t('profile.partner_commitments'), type: 'money', optional: true },
            { name: 'experience_years', label: t('need.experience_years'), type: 'number', optional: true },
        ],
    };
    const summary: Record<string, (item: Item) => [string, string]> = {
        contracts: (item) => [
            item.title,
            [money(item.value), date(item.completed_on), label('contract_role', item.role), item.is_public ? '' : t('profile.private')]
                .filter(Boolean)
                .join(' · '),
        ],
        turnovers: (item) => [num(item.financial_year), money(item.public_amount)],
        liquidity: (item) => [
            label('liquidity', item.kind),
            [money(item.amount), item.bank, item.expires_on && date(item.expires_on)].filter(Boolean).join(' · '),
        ],
        commitments: (item) => [
            item.title,
            `${money(item.contract_value)} · ${t('profile.billed')}: ${money(item.billed ?? '0')} · ${date(item.expected_completion)}`,
        ],
        enlistments: (item) => [
            item.organisation,
            [item.class, item.category, item.valid_until && date(item.valid_until)].filter(Boolean).join(' · '),
        ],
        personnel: (item) => [
            item.position,
            t('profile.person_line', { n: item.quantity, total: item.total_years, similar: item.similar_years }),
        ],
        equipment: (item) => [item.type, `${t('gap.count', { n: item.quantity })} · ${label('ownership', item.ownership)}`],
        partners: (item) => [item.name, item.average_turnover ? `${t('need.turnover')}: ${money(item.average_turnover)}` : ''],
    };
    const forms: Record<string, Field[]> = {
        identity: [
            { name: 'name', label: t('company.name') },
            { name: 'name_en', label: t('company.name_en'), optional: true },
            {
                name: 'business_type',
                label: t('profile.business_type'),
                type: 'select',
                options: options('business', ['proprietorship', 'partnership', 'limited', 'other']),
            },
            { name: 'founded_on', label: t('profile.founded_on'), type: 'date', hint: t('profile.founded_on_why') },
            { name: 'trade_licence', label: t('profile.trade_licence'), optional: true },
            { name: 'tin', label: t('profile.tin'), optional: true },
            { name: 'bin', label: t('company.bin'), optional: true },
            {
                name: 'egp_expires_on',
                label: t('profile.egp_expires_on'),
                type: 'date',
                optional: true,
                hint: t('profile.no_egp_password'),
            },
        ],
        preferences: [
            { name: 'work_types', label: t('profile.work_types'), type: 'many', options: types },
            {
                name: 'districts',
                label: t('profile.districts'),
                type: 'many',
                options: districts.map((item) => ({ value: item.code, label: named(item) })),
            },
            { name: 'min_value', label: t('filter.min'), type: 'money', optional: true },
            { name: 'max_value', label: t('filter.max'), type: 'money', optional: true },
            {
                name: 'methods',
                label: t('filter.method'),
                type: 'many',
                options: options('method', ['OTM', 'LTM', 'OSTETM', 'RFQ', 'RFQU', 'RFQL']),
            },
            { name: 'min_days', label: t('profile.min_days'), type: 'number' },
        ],
        best_year: [{ name: 'best_year_value', label: t('capacity.best'), type: 'money', hint: t('capacity.best_hint') }],
        declarations: [
            { name: 'debarred', label: t('profile.debarred'), type: 'yesno' },
            { name: 'in_litigation', label: t('profile.in_litigation'), type: 'yesno' },
        ],
    };
    const none: Record<string, Field> = {
        commitments: { name: 'has_ongoing_work', label: t('profile.has_ongoing_work'), type: 'yesno' },
        enlistments: { name: 'has_enlistment', label: t('profile.has_enlistment'), type: 'yesno' },
    };
    const order = [
        'identity',
        'preferences',
        'contracts',
        'turnovers',
        'liquidity',
        'best_year',
        'commitments',
        'enlistments',
        'personnel',
        'equipment',
        'declarations',
        'partners',
    ];
    const locked = company?.readOnly ?? false;
    // Chosen once, so that saving a part does not fold it away.
    const [opened] = useState(() => page.url.split('#')[1] ?? order.find((section) => completeness.sections[section] === false));

    return (
        <>
            <Head title={t('nav.profile')} />
            <Title note={t('profile.note')}>{t('nav.profile')}</Title>
            <div className="mb-6">
                <p className="mb-1.5 font-semibold">{t('profile.done', { percent: completeness.percent })}</p>
                <div
                    className="h-2.5 rounded-sm bg-sunk"
                    role="progressbar"
                    aria-valuenow={completeness.percent}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-label={t('nav.profile')}
                >
                    <div className="h-full rounded-sm bg-gecko" style={{ width: `${completeness.percent}%` }} />
                </div>
            </div>
            <div className="sheet divide-y divide-line">
                {order.map((section) => {
                    const rows = items[section];

                    return (
                        <details key={section} id={section} open={section === opened} className="group scroll-mt-4">
                            <summary className="flex min-h-14 cursor-pointer items-center gap-3 px-4 py-3 hover:bg-sunk/60">
                                <span
                                    className={`inline-flex size-6 shrink-0 items-center justify-center rounded-full border ${completeness.sections[section] ? 'border-good bg-good-wash text-good' : 'border-edge'}`}
                                >
                                    {completeness.sections[section] && <Check className="size-4" aria-label={t('profile.filled')} />}
                                </span>
                                <span className="font-display text-lg font-semibold">{label('section', section)}</span>
                                {rows && rows.length > 0 && <span className="ml-auto text-soft">{t('gap.count', { n: rows.length })}</span>}
                            </summary>
                            <div className="px-4 pt-1 pb-6 sm:pl-13">
                                <p className="mb-4 max-w-2xl text-soft">{t(`why.${section}` as Key)}</p>
                                {forms[section] && (
                                    <fieldset disabled={locked}>
                                        <Form
                                            columns
                                            action="/profile"
                                            method="patch"
                                            fields={forms[section]}
                                            values={Object.fromEntries(forms[section].map((field) => [field.name, values[field.name]]))}
                                        />
                                    </fieldset>
                                )}
                                {none[section] && rows.length === 0 && (
                                    <div className="mb-5">
                                        <Form
                                            action="/profile"
                                            method="patch"
                                            fields={[none[section]]}
                                            values={{ [none[section].name]: values[none[section].name] }}
                                        />
                                    </div>
                                )}
                                {rows && (
                                    <>
                                        {rows.length > 0 && (
                                            <ul className="mb-4 divide-y divide-line border-y border-line">
                                                {rows.map((item) => {
                                                    const [title, note] = summary[section](item);

                                                    return (
                                                        <li key={item.id} className="flex items-center gap-2 py-2">
                                                            <div className="min-w-0 flex-1">
                                                                <p className="font-medium wrap-anywhere">{title}</p>
                                                                <p className="text-sm text-soft">{note}</p>
                                                            </div>
                                                            {!locked && (
                                                                <>
                                                                    <button
                                                                        type="button"
                                                                        className="inline-flex size-11 shrink-0 items-center justify-center rounded text-teal hover:bg-sunk"
                                                                        aria-label={t('common.edit_named', { name: title })}
                                                                        onClick={() => setEditing({ section, item })}
                                                                    >
                                                                        <Pencil className="size-5" aria-hidden />
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        className="inline-flex size-11 shrink-0 items-center justify-center rounded text-stop hover:bg-sunk"
                                                                        aria-label={t('common.remove_named', { name: title })}
                                                                        onClick={() =>
                                                                            router.delete(to(`/profile/${section}/${item.id}`), {
                                                                                preserveScroll: true,
                                                                                preserveState: true,
                                                                            })
                                                                        }
                                                                    >
                                                                        <Trash2 className="size-5" aria-hidden />
                                                                    </button>
                                                                </>
                                                            )}
                                                        </li>
                                                    );
                                                })}
                                            </ul>
                                        )}
                                        <Button look="plain" disabled={locked} onClick={() => setEditing({ section, item: null })}>
                                            <Plus className="size-5" aria-hidden />
                                            {label('add', section)}
                                        </Button>
                                    </>
                                )}
                            </div>
                        </details>
                    );
                })}
            </div>

            <Dialog
                title={editing ? (editing.item ? label('section', editing.section) : label('add', editing.section)) : ''}
                open={editing !== null}
                onClose={() => setEditing(null)}
            >
                {editing && (
                    <Form
                        action={`/profile/${editing.section}${editing.item ? `/${editing.item.id}` : ''}`}
                        method={editing.item ? 'put' : 'post'}
                        fields={lists[editing.section]}
                        values={
                            editing.item
                                ? Object.fromEntries(
                                      lists[editing.section].map((field) => [field.name, forInputs(editing.item!)[field.name]]),
                                  )
                                : {}
                        }
                        onDone={() => setEditing(null)}
                    />
                )}
            </Dialog>
        </>
    );
}
