import { useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode, useId, useState } from 'react';
import { Button } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { forInput, parseMoney } from '@/lib/money';
import { to } from '@/lib/path';

export interface Option {
    value: string;
    label: string;
}

export interface Field {
    name: string;
    label: string;
    type?:
        | 'text'
        | 'email'
        | 'password'
        | 'tel'
        | 'number'
        | 'date'
        | 'datetime-local'
        | 'money'
        | 'select'
        | 'yesno'
        | 'check'
        | 'textarea'
        | 'many'
        | 'file';
    hint?: string;
    options?: Option[];
    optional?: boolean;
    autoComplete?: string;
    /** Shows the field only when this is true of the values so far. */
    when?: (values: Record<string, unknown>) => boolean;
    inputMode?: 'numeric' | 'text';
    rows?: number;
}

type Values = Record<string, any>;

/** Tells people how their amount was read before they save it. */
export function MoneyEcho({ value }: { value: string }) {
    const { t, money, short } = useText();
    if (!value) {
        return null;
    }
    const amount = parseMoney(value);

    return (
        <p className={`mt-1 text-sm ${amount ? 'text-good' : 'text-gap'}`}>
            {amount ? t('money.read_as', { full: money(amount), short: short(amount) }) : t('money.unclear')}
        </p>
    );
}

export function FieldRow({ field, value, error, onChange }: { field: Field; value: any; error?: string; onChange: (value: any) => void }) {
    const id = useId();
    const { t } = useText();
    const type = field.type ?? 'text';
    const common = { id, 'aria-invalid': !!error, 'aria-describedby': error || field.hint ? `${id}-note` : undefined, className: 'field' };
    const isGroup = type === 'yesno' || type === 'many';
    let input: ReactNode;
    if (type === 'select') {
        input = (
            <select {...common} value={value ?? ''} onChange={(event) => onChange(event.target.value)}>
                {(field.optional || !value) && <option value="">{t('common.choose')}</option>}
                {field.options?.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        );
    } else if (type === 'textarea') {
        input = <textarea {...common} rows={field.rows ?? 3} value={value ?? ''} onChange={(event) => onChange(event.target.value)} />;
    } else if (type === 'file') {
        input = <input {...common} type="file" onChange={(event) => onChange(event.target.files?.[0] ?? null)} />;
    } else if (type === 'yesno') {
        input = (
            <div className="flex flex-wrap gap-2">
                {[true, false].map((answer) => (
                    <label
                        key={String(answer)}
                        className="field flex w-auto cursor-pointer items-center gap-2 pr-5 has-checked:border-teal has-checked:bg-note-wash"
                    >
                        <input
                            type="radio"
                            name={id}
                            className="size-4 accent-teal"
                            checked={value === answer}
                            onChange={() => onChange(answer)}
                        />
                        {t(answer ? 'common.yes' : 'common.no')}
                    </label>
                ))}
            </div>
        );
    } else if (type === 'many') {
        const chosen: string[] = value ?? [];
        input = (
            <div className="flex flex-wrap gap-2">
                {field.options?.map((option) => (
                    <label
                        key={option.value}
                        className="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-edge bg-sheet px-3 has-checked:border-teal has-checked:bg-note-wash"
                    >
                        <input
                            type="checkbox"
                            className="size-4 accent-teal"
                            checked={chosen.includes(option.value)}
                            onChange={(event) =>
                                onChange(event.target.checked ? [...chosen, option.value] : chosen.filter((item) => item !== option.value))
                            }
                        />
                        {option.label}
                    </label>
                ))}
            </div>
        );
    } else {
        input = (
            <input
                {...common}
                type={type === 'money' ? 'text' : type}
                inputMode={field.inputMode}
                autoComplete={field.autoComplete ?? (type === 'money' ? 'off' : undefined)}
                value={value ?? ''}
                required={!field.optional}
                onChange={(event) => onChange(event.target.value)}
            />
        );
    }
    const name = (
        <>
            {field.label}
            {field.optional && <span className="font-normal text-soft"> ({t('common.optional')})</span>}
        </>
    );
    const notes = (
        <>
            {type === 'money' && <MoneyEcho value={value ?? ''} />}
            {(error || field.hint) && (
                <p id={`${id}-note`} className={`mt-1 text-sm ${error ? 'font-medium text-stop' : 'text-soft'}`}>
                    {error ?? field.hint}
                </p>
            )}
        </>
    );

    if (type === 'check') {
        return (
            <div>
                <label className="flex min-h-11 cursor-pointer items-center gap-3">
                    <input
                        type="checkbox"
                        className="size-5 shrink-0 accent-teal"
                        checked={!!value}
                        onChange={(event) => onChange(event.target.checked)}
                    />
                    <span className="font-medium">{field.label}</span>
                </label>
                {notes}
            </div>
        );
    }

    return isGroup ? (
        <fieldset>
            <legend className="mb-1 font-medium">{name}</legend>
            {input}
            {notes}
        </fieldset>
    ) : (
        <div>
            <label htmlFor={id} className="mb-1 block font-medium">
                {name}
            </label>
            {input}
            {notes}
        </div>
    );
}

interface Props {
    fields: Field[];
    action: string;
    method?: 'post' | 'put' | 'patch' | 'delete';
    values?: Values;
    submit?: string;
    look?: 'main' | 'danger' | 'plain';
    onDone?: () => void;
    /** Clears the form after saving, for lists that people add to. */
    reset?: boolean;
    children?: ReactNode;
    columns?: boolean;
}

const start = (field: Field): unknown =>
    field.type === 'many' ? [] : field.type === 'check' ? false : field.type === 'yesno' || field.type === 'file' ? null : '';

/** Every form in the app: labelled fields, errors beside them, and one button that says what it does. */
export function Form({ fields, action, method = 'post', values = {}, submit, look = 'main', onDone, reset, children, columns }: Props) {
    const { t } = useText();
    const [saved, setSaved] = useState(false);
    const form = useForm<Values>({
        ...values,
        ...Object.fromEntries(
            fields.map((field) => [
                field.name,
                field.type === 'money' ? forInput(values[field.name]) : (values[field.name] ?? start(field)),
            ]),
        ),
    });
    const shown = fields.filter((field) => field.when?.(form.data) ?? true);
    const hasFile = fields.some((field) => field.type === 'file');

    function send(event: FormEvent) {
        event.preventDefault();
        setSaved(false);
        const names = new Set([...shown.map((field) => field.name), ...Object.keys(values)]);
        // Files travel only by POST, so the real method goes along as a field.
        form.transform((data) => ({
            ...Object.fromEntries(Object.entries(data).filter(([name]) => names.has(name))),
            ...(hasFile && method !== 'post' ? { _method: method } : {}),
        }));
        form.submit(hasFile ? 'post' : method, to(action), {
            preserveScroll: true,
            onSuccess: () => {
                setSaved(true);
                if (reset) {
                    form.reset();
                }
                onDone?.();
            },
        });
    }
    const loose = Object.entries(form.errors).filter(
        ([name]) => !shown.some((field) => name === field.name || name.startsWith(`${field.name}.`)),
    );

    return (
        <form onSubmit={send} className="grid gap-4" noValidate>
            <div className={columns ? 'grid items-start gap-4 sm:grid-cols-2' : 'grid gap-4'}>
                {shown.map((field) => (
                    <div key={field.name} className={columns && ['many', 'textarea'].includes(field.type ?? '') ? 'sm:col-span-2' : ''}>
                        <FieldRow
                            field={field}
                            value={form.data[field.name]}
                            error={
                                (form.errors as Record<string, string>)[field.name] ??
                                Object.entries(form.errors).find(([name]) => name.startsWith(`${field.name}.`))?.[1]
                            }
                            onChange={(value) => form.setData(field.name, value)}
                        />
                    </div>
                ))}
            </div>
            {children}
            {loose.map(([name, message]) => (
                <p key={name} role="alert" className="font-medium text-stop">
                    {String(message)}
                </p>
            ))}
            <div className="flex items-center gap-3">
                <Button type="submit" look={look} disabled={form.processing}>
                    {form.processing ? t('common.saving') : (submit ?? t('common.save'))}
                </Button>
                {saved && !form.isDirty && (
                    <span role="status" className="text-good">
                        {t('common.saved')}
                    </span>
                )}
            </div>
        </form>
    );
}
