import type { PDFDocumentProxy } from 'pdfjs-dist';
import { asset } from '@/lib/path';
import type { PageText } from '@/lib/pages';

/**
 * Reads a tender PDF inside the browser. The file is never uploaded.
 * This module is loaded only on the analysis page, because PDF.js and the OCR engine are large.
 */
export async function openPdf(file: File): Promise<PDFDocumentProxy> {
    const [pdfjs, worker] = await Promise.all([import('pdfjs-dist'), import('pdfjs-dist/build/pdf.worker.min.mjs?url')]);
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default;

    return pdfjs.getDocument({
        data: new Uint8Array(await file.arrayBuffer()),
        cMapUrl: asset('/pdf/cmaps/'),
        cMapPacked: true,
        standardFontDataUrl: asset('/pdf/standard_fonts/'),
        wasmUrl: asset('/pdf/wasm/'),
        // A scanned page must not use more memory than a phone has.
        maxImageSize: 50_000_000,
    }).promise;
}

export async function readText(pdf: PDFDocumentProxy, onPage: (page: number) => void, signal: AbortSignal): Promise<PageText[]> {
    const pages: PageText[] = [];
    for (let number = 1; number <= pdf.numPages; number++) {
        signal.throwIfAborted();
        const page = await pdf.getPage(number);
        const { items } = await page.getTextContent();
        pages.push({ page: number, text: items.map((item) => ('str' in item ? item.str + (item.hasEOL ? '\n' : ' ') : '')).join('') });
        page.cleanup();
        onPage(number);
    }

    return pages;
}

/** Reads pictures of pages with Tesseract, in English and Bangla. */
export async function readScans(
    pdf: PDFDocumentProxy,
    numbers: number[],
    onPage: (done: number) => void,
    signal: AbortSignal,
): Promise<PageText[]> {
    const { createWorker, OEM } = await import('tesseract.js');
    const worker = await createWorker(['eng', 'ben'], OEM.LSTM_ONLY, {
        workerPath: asset('/ocr/worker.min.js'),
        corePath: asset('/ocr'),
        langPath: asset('/ocr'),
        workerBlobURL: false,
    });
    const canvas = document.createElement('canvas');
    const pages: PageText[] = [];
    try {
        for (const [index, number] of numbers.entries()) {
            signal.throwIfAborted();
            const page = await pdf.getPage(number);
            const size = page.getViewport({ scale: 1 });
            // About 200 dots an inch reads well without filling a phone's memory.
            const viewport = page.getViewport({ scale: Math.min(2.8, 2400 / Math.max(size.width, size.height)) });
            canvas.width = viewport.width;
            canvas.height = viewport.height;
            await page.render({ canvas, viewport }).promise;
            const { data } = await worker.recognize(canvas);
            pages.push({ page: number, text: data.text });
            page.cleanup();
            onPage(index + 1);
        }
    } finally {
        await worker.terminate();
        canvas.width = 0;
    }

    return pages;
}
