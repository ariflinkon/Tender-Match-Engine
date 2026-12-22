import { Head, useForm } from '@inertiajs/react';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import { FileText, ScanText } from 'lucide-react';
import { type DragEvent, useEffect, useRef, useState } from 'react';
import { FieldRow } from '@/components/form';
import { Button, Notice, Section, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { englishDigits } from '@/lib/money';
import { dataSheetPages, isScan, MAX_CHARS, type PageText, readRange, writeRange } from '@/lib/pages';
import { to } from '@/lib/path';
import type { TenderRow } from '@/types';

interface Props {
    tender: TenderRow;
    types: string[];
    suggested: string | null;
    used: number;
    limit: number | null;
}

type Progress = { step: 'text' | 'ocr'; done: number; total: number };

export default function CreateAnalysis({ tender, types, suggested, used, limit }: Props) {
    const { t, num, label } = useText();
    const [pdf, setPdf] = useState<PDFDocumentProxy | null>(null);
    const [pages, setPages] = useState<PageText[]>([]);
    const [range, setRange] = useState('');
    const [progress, setProgress] = useState<Progress | null>(null);
    const [problem, setProblem] = useState<'open' | 'ocr' | null>(null);
    const stop = useRef<AbortController | null>(null);
    const form = useForm<{ method: string; document_type: string; pages: { page: number; text: string }[] }>({
        method: 'text',
        document_type: '',
        pages: [],
    });
    const full = limit !== null && used >= limit;
    const chosen = readRange(range, pages.length);
    const scans = chosen.filter((page) => isScan(pages[page - 1]?.text ?? ''));

    useEffect(() => () => stop.current?.abort(), []);

    async function open(file: File | undefined) {
        if (!file) {
            return;
        }
        stop.current?.abort();
        const control = (stop.current = new AbortController());
        setProblem(null);
        setPages([]);
        setProgress({ step: 'text', done: 0, total: 1 });
        try {
            const reader = await import('@/lib/reader');
            const document = await reader.openPdf(file);
            const found = await reader.readText(
                document,
                (done) => setProgress({ step: 'text', done, total: document.numPages }),
                control.signal,
            );
            setPdf(document);
            setPages(found);
            setRange(writeRange(dataSheetPages(found)));
        } catch (error) {
            if (!control.signal.aborted) {
                console.error(error);
                setProblem('open');
            }
        } finally {
            setProgress(null);
        }
    }

    async function send() {
        let read = chosen.map((page) => pages[page - 1]);
        let method = 'text';
        if (pdf && scans.length > 0) {
            const control = (stop.current = new AbortController());
            setProgress({ step: 'ocr', done: 0, total: scans.length });
            try {
                const reader = await import('@/lib/reader');
                const texts = await reader.readScans(
                    pdf,
                    scans,
                    (done) => setProgress({ step: 'ocr', done, total: scans.length }),
                    control.signal,
                );
                read = read.map((page) => texts.find((item) => item.page === page.page) ?? page);
                method = 'ocr';
            } catch (error) {
                if (!control.signal.aborted) {
                    console.error(error);
                    setProblem('ocr');
                }

                return;
            } finally {
                setProgress(null);
            }
        }
        submit(
            method,
            read.map(({ page, text }) => ({ page, text: text.slice(0, MAX_CHARS) })),
        );
    }

    function submit(method: string, list: { page: number; text: string }[]) {
        form.transform((data) => ({ ...data, method, document_type: data.document_type || null, pages: list }));
        form.post(to(`/tenders/${tender.id}/analysis`));
    }

    const drop = (event: DragEvent) => {
        event.preventDefault();
        void open(event.dataTransfer.files[0]);
    };
    const error = Object.values(form.errors)[0];

    return (
        <>
            <Head title={t('analysis.new')} />
            <Title note={tender.title}>{t('analysis.new')}</Title>
            {limit !== null && (
                <Notice tone={full ? 'gap' : 'dull'} className="mb-6">
                    {t(full ? 'analysis.limit_reached' : 'analysis.used', { used, limit })}
                </Notice>
            )}
            {!full && (
                <>
                    <Section title={t('analysis.type')} note={suggested ? t('analysis.type_suggested', { type: suggested }) : undefined}>
                        <div className="max-w-sm">
                            <FieldRow
                                field={{
                                    name: 'document_type',
                                    label: t('analysis.type_label'),
                                    type: 'select',
                                    optional: true,
                                    options: types.map((value) => ({ value, label: `${value} · ${label('std', value)}` })),
                                    hint: t('analysis.type_hint'),
                                }}
                                value={form.data.document_type}
                                onChange={(value) => form.setData('document_type', value)}
                            />
                        </div>
                    </Section>
                    <Section title={t('analysis.file')} note={t('analysis.private')}>
                        <label
                            onDragOver={(event) => event.preventDefault()}
                            onDrop={drop}
                            className="flex cursor-pointer flex-col items-center gap-2 rounded-md border-2 border-dashed border-edge bg-sheet px-4 py-9 text-center focus-within:border-teal hover:bg-sunk"
                        >
                            <FileText className="size-8 text-teal" aria-hidden />
                            <span className="font-semibold">{t('analysis.choose')}</span>
                            <span className="text-sm text-soft">{t('analysis.choose_note')}</span>
                            <input
                                type="file"
                                accept="application/pdf,.pdf"
                                className="sr-only"
                                disabled={progress !== null}
                                onChange={(event) => void open(event.target.files?.[0])}
                            />
                        </label>
                        {progress && (
                            <div className="mt-4" role="status">
                                <p className="mb-1 font-medium">
                                    {t(progress.step === 'text' ? 'analysis.reading' : 'analysis.scanning', {
                                        done: progress.done,
                                        total: progress.total,
                                    })}
                                </p>
                                <progress className="h-3 w-full accent-gecko" value={progress.done} max={progress.total} />
                                <Button look="quiet" className="-ml-4" onClick={() => stop.current?.abort()}>
                                    {t('common.cancel')}
                                </Button>
                            </div>
                        )}
                        {problem && (
                            <Notice tone="stop" className="mt-4">
                                {t(`analysis.problem_${problem}`)}
                            </Notice>
                        )}
                        {pages.length > 0 && !progress && (
                            <div className="mt-6 grid gap-4">
                                <div className="max-w-sm">
                                    <FieldRow
                                        field={{
                                            name: 'range',
                                            label: t('analysis.pages', { total: pages.length }),
                                            hint: t(range ? 'analysis.pages_found' : 'analysis.pages_pick'),
                                        }}
                                        value={num(range)}
                                        onChange={(value) => setRange(englishDigits(value))}
                                    />
                                </div>
                                {scans.length > 0 && (
                                    <Notice>
                                        <ScanText className="mr-2 inline size-5" aria-hidden />
                                        {t('analysis.scan_note', { n: scans.length })}
                                    </Notice>
                                )}
                                <div>
                                    <Button onClick={() => void send()} disabled={chosen.length === 0 || form.processing}>
                                        {t(scans.length > 0 ? 'analysis.scan_and_read' : 'analysis.read', { n: chosen.length })}
                                    </Button>
                                </div>
                            </div>
                        )}
                        {error && (
                            <Notice tone="stop" className="mt-4">
                                {error}
                            </Notice>
                        )}
                    </Section>
                    <Section title={t('analysis.manual')} note={t('analysis.manual_note')}>
                        <Button look="plain" disabled={form.processing || progress !== null} onClick={() => submit('manual', [])}>
                            {t('analysis.manual_start')}
                        </Button>
                    </Section>
                </>
            )}
        </>
    );
}
