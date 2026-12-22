// Copies what the browser needs to read PDFs and scans into public/, so nothing loads from another site.
import { copyFileSync, cpSync, mkdirSync } from 'node:fs';

const ocr = [
    'tesseract.js/dist/worker.min.js',
    'tesseract.js-core/tesseract-core-lstm.wasm.js',
    'tesseract.js-core/tesseract-core-simd-lstm.wasm.js',
    'tesseract.js-core/tesseract-core-relaxedsimd-lstm.wasm.js',
    '@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz',
    '@tesseract.js-data/ben/4.0.0_best_int/ben.traineddata.gz',
];

mkdirSync('public/ocr', { recursive: true });
for (const file of ocr) {
    copyFileSync(`node_modules/${file}`, `public/ocr/${file.split('/').pop()}`);
}
for (const folder of ['cmaps', 'standard_fonts', 'wasm']) {
    cpSync(`node_modules/pdfjs-dist/${folder}`, `public/pdf/${folder}`, { recursive: true });
}
