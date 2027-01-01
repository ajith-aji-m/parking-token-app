/**
 * Finds a number plate anywhere in a camera picture and reads it. Runs beside the page, so the page never
 * stops, and on the phone, so no picture leaves it. The two models come from scripts/get-plate-reader.mjs.
 */

import type * as Ort from 'onnxruntime-web/wasm';
import { cutPart, decode, LINE, places, views, type Box, type Reading } from './plate-math';

/** `photo` is the plate itself, to compare with what was read. */
export type Seen = { box: Box | null; reading: Reading | null; photo?: Blob };
type Ask = { id: number; base: string; frame?: ImageBitmap };

const FINDER = 384; // the finder takes a square picture of this size
export const GOOD = 0.75; // in tests on real photos, wrong readings stayed below this with few exceptions
const CACHE = 'plate-reader-2'; // raise it when a file below changes
const FILES = { wasm: 'ort.wasm.bin', finder: 'plate-finder.onnx', reader: 'plate-text.onnx' };
const TOTAL = 19_400_000;

type Models = { ort: typeof Ort; finder: Ort.InferenceSession; reader: Ort.InferenceSession };
let models: Promise<Models> | null = null;
let loaded = 0;
let lastTilt = 0;

/** From the phone's storage, or from the server the first time. */
async function file(base: string, name: string): Promise<ArrayBuffer> {
    const url = `${base}/ocr/${name}`;
    const cache = await caches.open(CACHE).catch(() => null);
    const kept = await cache?.match(url);
    if (kept) return kept.arrayBuffer();

    const response = await fetch(url);
    if (!response.ok || !response.body) throw new Error(`${name}: ${response.status}`);
    const parts: Uint8Array<ArrayBuffer>[] = [];
    for (const from = response.body.getReader(); ; ) {
        const { done, value } = await from.read();
        if (done) break;
        parts.push(value as Uint8Array<ArrayBuffer>);
        loaded += value.length;
        postMessage({ progress: Math.min(0.99, loaded / TOTAL) });
    }
    const whole = new Blob(parts);
    await cache?.put(url, new Response(whole)).catch(() => null); // storage may be full; then it loads again next time
    return whole.arrayBuffer();
}

async function load(base: string): Promise<Models> {
    for (const name of await caches.keys().catch(() => [])) if (name.startsWith('plate-reader-') && name !== CACHE) await caches.delete(name);

    const [packed, finder, reader, glue] = await Promise.all([
        file(base, FILES.wasm),
        file(base, FILES.finder),
        file(base, FILES.reader),
        fetch(`${base}/ocr/ort-glue.mjs`).then((r) => r.text()),
    ]);
    const ort: typeof Ort = await import(/* @vite-ignore */ `${base}/ocr/ort.mjs`);
    ort.env.wasm.wasmBinary = await new Response(new Blob([packed]).stream().pipeThrough(new DecompressionStream('gzip'))).arrayBuffer();
    // As a blob it takes this page's headers, which helpers on more processor cores need.
    ort.env.wasm.wasmPaths = { mjs: URL.createObjectURL(new Blob([glue], { type: 'text/javascript' })) };
    ort.env.wasm.numThreads = self.crossOriginIsolated ? Math.min(4, navigator.hardwareConcurrency || 1) : 1;
    return {
        ort,
        finder: await ort.InferenceSession.create(new Uint8Array(finder)),
        reader: await ort.InferenceSession.create(new Uint8Array(reader)),
    };
}

const picture = new OffscreenCanvas(1, 1);
const small = new OffscreenCanvas(FINDER, FINDER);
const pictureContext = picture.getContext('2d', { willReadFrequently: true })!;
const smallContext = small.getContext('2d', { willReadFrequently: true })!;

/** The plate to read: the biggest one, and rather in the middle than at the side. */
async function find({ ort, finder }: Models, frame: ImageBitmap): Promise<Box | null> {
    const scale = Math.min(FINDER / frame.width, FINDER / frame.height);
    const [w, h] = [frame.width * scale, frame.height * scale];
    const [left, top] = [(FINDER - w) / 2, (FINDER - h) / 2];
    smallContext.fillStyle = 'rgb(114 114 114)'; // what the finder was taught to ignore
    smallContext.fillRect(0, 0, FINDER, FINDER);
    smallContext.imageSmoothingQuality = 'medium';
    smallContext.drawImage(frame, left, top, w, h);
    const { data } = smallContext.getImageData(0, 0, FINDER, FINDER);
    const size = FINDER * FINDER;
    const input = new Float32Array(size * 3);
    for (let i = 0; i < size; i++) for (let c = 0; c < 3; c++) input[c * size + i] = data[i * 4 + c] / 255;

    const answer = Object.values(await finder.run({ [finder.inputNames[0]]: new ort.Tensor('float32', input, [1, 3, FINDER, FINDER]) }))[0];
    let best: Box | null = null;
    let bestValue = 0;
    for (let i = 0; i < answer.dims[0]; i++) {
        const [, x1, y1, x2, y2, , score] = (answer.data as Float32Array).subarray(i * 7, i * 7 + 7);
        if (score < 0.4) continue;
        const box = { x: (x1 - left) / scale, y: (y1 - top) / scale, w: (x2 - x1) / scale, h: (y2 - y1) / scale, score };
        const side = Math.hypot((box.x + box.w / 2) / frame.width - 0.5, (box.y + box.h / 2) / frame.height - 0.5);
        const value = Math.sqrt(box.w * box.h) * score * (1 - 0.7 * side);
        if (box.w >= 36 && value > bestValue) [best, bestValue] = [box, value];
    }
    return best;
}

async function read({ ort, reader }: Models, frame: ImageBitmap, box: Box): Promise<Reading | null> {
    // Only the part around the plate, because copying a whole picture is slow.
    const edge = box.w * 0.1;
    const [x, y] = [Math.max(0, Math.floor(box.x - edge)), Math.max(0, Math.floor(box.y - edge))];
    const width = Math.min(frame.width - x, Math.ceil(box.w + 2 * edge));
    const height = Math.min(frame.height - y, Math.ceil(box.h + 2 * edge));
    [picture.width, picture.height] = [width, height];
    pictureContext.drawImage(frame, x, y, width, height, 0, 0, width, height);
    const image = pictureContext.getImageData(0, 0, width, height);
    const here = { ...box, x: box.x - x, y: box.y - y };

    const size = LINE.width * LINE.height;
    let best: Reading | null = null;
    // A plate keeps its tilt from one picture to the next, so start with the tilt that worked.
    const order = views(here).sort((a, b) => Math.abs(a.tilt - lastTilt) - Math.abs(b.tilt - lastTilt));
    for (const view of order.slice(0, 7)) {
        const count = view.parts.length;
        const pixels = new Uint8Array(count * size * 3);
        view.parts.forEach((part, i) => cutPart(image, view, part, pixels, i * size * 3));
        const input = new Float32Array(pixels.length);
        for (let n = 0; n < count; n++) {
            for (let i = 0; i < size; i++) {
                // Blue first, and from -1 to 1.
                for (let c = 0; c < 3; c++) input[(n * 3 + c) * size + i] = pixels[(n * size + i) * 3 + 2 - c] / 127.5 - 1;
            }
        }
        const answer = Object.values(
            await reader.run({ [reader.inputNames[0]]: new ort.Tensor('float32', input, [count, 3, LINE.height, LINE.width]) }),
        )[0];
        const [, steps, kinds] = answer.dims;
        const reading = decode(view.parts.map((_, i) => places(answer.data as Float32Array, steps, kinds, i * steps * kinds)));
        if (reading && reading.score > (best?.score ?? 0)) {
            best = reading;
            if (reading.score >= GOOD) lastTilt = view.tilt;
        }
        if (best && best.score > 0.93) break;
    }
    return best;
}

self.onmessage = async ({ data: { id, base, frame } }: MessageEvent<Ask>) => {
    try {
        models ??= load(base).catch((error) => {
            models = null; // so the next try loads again
            throw error;
        });
        const ready = await models;
        const seen: Seen = { box: null, reading: null };
        if (frame) {
            seen.box = await find(ready, frame);
            if (seen.box) seen.reading = await read(ready, frame, seen.box);
            if (seen.reading && seen.reading.score >= GOOD) seen.photo = await picture.convertToBlob({ type: 'image/jpeg', quality: 0.9 });
        }
        postMessage({ id, seen });
    } catch (error) {
        postMessage({ id, error: String(error) });
    } finally {
        frame?.close();
    }
};
