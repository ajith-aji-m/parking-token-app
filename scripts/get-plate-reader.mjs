// Puts the plate scanner's files in public/ocr, so phones get them from this server.
// Runs by itself before `npm run build` and `npm run dev`. The two models are downloaded once and checked.
//
// plate-finder: YOLOv9 tiny from github.com/ankandrew/open-image-models (MIT)
// plate-text:   PP-OCRv5 English from PaddleOCR (Apache 2.0), as ONNX from huggingface.co/monkt/paddleocr-onnx
import { Buffer } from 'node:buffer';
import { createHash } from 'node:crypto';
import { copyFileSync, existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

const TO = 'public/ocr';
const ORT = 'node_modules/onnxruntime-web/dist';
const MODELS = [
    {
        name: 'plate-finder.onnx',
        url: 'https://github.com/ankandrew/open-image-models/releases/download/assets/yolo-v9-t-384-license-plates-end2end.onnx',
        sha256: '888397b96d761c89db40bc9c305838e8652660f5e282c2cadebbe8d2951a77a8',
    },
    {
        name: 'plate-text.onnx',
        url: 'https://huggingface.co/monkt/paddleocr-onnx/resolve/7b02d0a30a07ba2b92ad1ff5a8941ae2c633de65/languages/english/rec.onnx',
        sha256: '4e16deb22c4da6468bdca539b2cd3c8687825538b67109177c47d359ab994cd7',
    },
];
const sha256 = (data) => createHash('sha256').update(data).digest('hex');

mkdirSync(TO, { recursive: true });
copyFileSync(`${ORT}/ort.wasm.min.mjs`, `${TO}/ort.mjs`);
copyFileSync(`${ORT}/ort-wasm-simd-threaded.mjs`, `${TO}/ort-glue.mjs`);
// 15 MB becomes 4 MB. Packed here, so it does not depend on the web server's settings.
writeFileSync(`${TO}/ort.wasm.bin`, gzipSync(readFileSync(`${ORT}/ort-wasm-simd-threaded.wasm`), { level: 9 }));

await Promise.all(
    MODELS.map(async ({ name, url, sha256: wanted }) => {
        const path = `${TO}/${name}`;
        if (existsSync(path) && sha256(readFileSync(path)) === wanted) return;
        const response = await fetch(url);
        if (!response.ok) throw new Error(`${name}: ${url} answered ${response.status}`);
        const data = Buffer.from(await response.arrayBuffer());
        if (sha256(data) !== wanted) throw new Error(`${name} is not the file that was tested. Not saved.`);
        writeFileSync(path, data);
    }),
);
