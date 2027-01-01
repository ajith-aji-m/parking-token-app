// Puts the plate reader's files in public/ocr, so phones get them from this server and not from a CDN.
// Runs by itself before `npm run build` and `npm run dev`.
import { copyFileSync, mkdirSync } from 'node:fs';

mkdirSync('public/ocr', { recursive: true });
for (const file of [
    'tesseract.js/dist/worker.min.js',
    'tesseract.js-core/tesseract-core-lstm.wasm.js',
    'tesseract.js-core/tesseract-core-simd-lstm.wasm.js',
    'tesseract.js-core/tesseract-core-relaxedsimd-lstm.wasm.js',
    '@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz',
]) {
    copyFileSync(`node_modules/${file}`, `public/ocr/${file.split('/').pop()}`);
}
