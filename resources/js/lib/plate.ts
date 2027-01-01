/** Finds an Indian number plate in what the camera read, and runs the reader on the phone itself. */

import type { Worker } from 'tesseract.js';

const STATES = new Set(
    'AN AP AR AS BR CG CH DD DL DN GA GJ HP HR JH JK KA KL LA LD MH ML MN MP MZ NL OD OR PB PY RJ SK TG TN TR TS UA UK UP WB'.split(' '),
);

// Shapes that readers mix up. Each place in a plate is known to be a letter or a digit.
const AS_DIGIT: Record<string, string> = { O: '0', Q: '0', D: '0', I: '1', L: '1', Z: '2', A: '4', S: '5', G: '6', T: '7', B: '8' };
const AS_LETTER: Record<string, string> = { '0': 'O', '1': 'I', '2': 'Z', '4': 'A', '5': 'S', '6': 'G', '7': 'T', '8': 'B' };

// L = letter, D = digit. TN 01 AB 1234 and its shorter forms, then the 22 BH 1234 AA series.
const SHAPES = [
    ...['LLL', 'LL', 'L', ''].flatMap((series) => ['LLDD', 'LLD'].map((start) => `${start}${series}DDDD`)),
    ...['LL', 'L'].map((end) => `DDLLDDDD${end}`),
];

function fit(text: string, shape: string): { plate: string; changes: number } | null {
    let plate = '';
    let changes = 0;
    for (let i = 0; i < shape.length; i++) {
        const isRight = shape[i] === 'D' ? /\d/ : /[A-Z]/;
        const c = isRight.test(text[i]) ? text[i] : (shape[i] === 'D' ? AS_DIGIT : AS_LETTER)[text[i]];
        if (!c) return null;
        if (c !== text[i]) changes++;
        plate += c;
    }
    const state = plate.slice(0, 2);
    // Only Delhi has one-digit district codes (DL 3C AF 5030), and no code is zero.
    const known = shape.startsWith('DD')
        ? plate.slice(2, 4) === 'BH'
        : STATES.has(state) && (shape[3] === 'D' ? plate.slice(2, 4) !== '00' : state === 'DL' && plate[2] !== '0');
    return known ? { plate, changes } : null;
}

/** The plate in the text, or null. Prefers the fewest corrected and unused characters, then the longest plate. */
export function findPlate(text: string): string | null {
    const clean = text.toUpperCase().replace(/[^A-Z0-9]/g, '');
    let best: { plate: string; cost: number } | null = null;
    for (const shape of SHAPES) {
        // Without series letters, a half-read plate would pass with a letter or two turned into digits.
        const allowed = /^LLD+$/.test(shape) ? 0 : 2;
        for (let at = 0; at + shape.length <= clean.length; at++) {
            const found = fit(clean.slice(at, at + shape.length), shape);
            if (!found || found.changes > allowed) continue;
            const cost = found.changes + clean.length - shape.length;
            if (!best || cost < best.cost || (cost === best.cost && found.plate.length > best.plate.length)) best = { plate: found.plate, cost };
        }
    }
    return best?.plate ?? null;
}

/**
 * Only the shapes that could be a plate's characters, black on white. Drops the plate's border,
 * screws and everything around it. `light` looks for light characters, as on green electric plates.
 */
export function onlyCharacters(picture: HTMLCanvasElement, light: boolean): HTMLCanvasElement {
    const { width: w, height: h } = picture;
    const source = picture.getContext('2d')!.getImageData(0, 0, w, h).data;

    // A running sum, so the average around any point is quick. Shade on part of the plate then does no harm.
    const sum = new Float64Array((w + 1) * (h + 1));
    for (let y = 0; y < h; y++) {
        let row = 0;
        for (let x = 0; x < w; x++) {
            row += source[(y * w + x) * 4];
            sum[(y + 1) * (w + 1) + x + 1] = sum[y * (w + 1) + x + 1] + row;
        }
    }
    const reach = Math.round(h / 8);
    const ink = new Uint8Array(w * h);
    for (let y = 0; y < h; y++) {
        const top = Math.max(0, y - reach);
        const bottom = Math.min(h, y + reach + 1);
        for (let x = 0; x < w; x++) {
            const left = Math.max(0, x - reach);
            const right = Math.min(w, x + reach + 1);
            const total = sum[bottom * (w + 1) + right] - sum[top * (w + 1) + right] - sum[bottom * (w + 1) + left] + sum[top * (w + 1) + left];
            const average = total / ((bottom - top) * (right - left));
            const value = source[(y * w + x) * 4];
            ink[y * w + x] = (light ? value > average + 12 : value < average - 12) ? 1 : 0;
        }
    }

    const shapes: { points: number[]; height: number }[] = [];
    for (let start = 0; start < ink.length; start++) {
        if (!ink[start]) continue;
        const points = [start];
        ink[start] = 0;
        let [minX, maxX, minY, maxY] = [w, 0, h, 0];
        for (let i = 0; i < points.length; i++) {
            const x = points[i] % w;
            const y = (points[i] - x) / w;
            minX = Math.min(minX, x);
            maxX = Math.max(maxX, x);
            minY = Math.min(minY, y);
            maxY = Math.max(maxY, y);
            for (const next of [x > 0 && points[i] - 1, x < w - 1 && points[i] + 1, y > 0 && points[i] - w, y < h - 1 && points[i] + w]) {
                if (next !== false && ink[next]) {
                    ink[next] = 0;
                    points.push(next);
                }
            }
        }
        const height = maxY - minY + 1;
        const width = maxX - minX + 1;
        if (height > h * 0.07 && height < h * 0.6 && width < height * 1.4 && points.length > height * width * 0.15) {
            shapes.push({ points, height });
        }
    }
    // A plate's characters are about the same height.
    const usual = shapes.map((s) => s.height).sort((a, b) => a - b)[Math.floor(shapes.length / 2)] ?? 0;

    const clean = document.createElement('canvas');
    clean.width = w;
    clean.height = h;
    const context = clean.getContext('2d')!;
    const image = context.createImageData(w, h);
    image.data.fill(255);
    for (const shape of shapes) {
        if (shape.height < usual * 0.7 || shape.height > usual * 1.4) continue;
        for (const point of shape.points) image.data.fill(0, point * 4, point * 4 + 3);
    }
    context.putImageData(image, 0, 0);
    return clean;
}

let reader: Promise<Worker> | null = null;

/** Loaded on the first scan (about 7 MB, then kept by the browser). */
function getReader(): Promise<Worker> {
    reader ??= (async () => {
        const { createWorker, PSM } = await import('tesseract.js');
        const worker = await createWorker('eng', 1, { workerPath: '/ocr/worker.min.js', corePath: '/ocr', langPath: '/ocr' });
        // A block, not a line: bikes, autos and trucks have plates in two lines.
        await worker.setParameters({ tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', tessedit_pageseg_mode: PSM.SINGLE_BLOCK });
        return worker;
    })().catch((error) => {
        reader = null; // so the next scan tries again
        throw error;
    });
    return reader;
}

/**
 * Reads one picture after another until two agree on a plate. Each picture is cleaned
 * in a different way, because what works depends on the plate and the light.
 */
export function plateScanner() {
    const clean = [
        (p: HTMLCanvasElement) => onlyCharacters(p, false),
        (p: HTMLCanvasElement) => p,
        (p: HTMLCanvasElement) => onlyCharacters(p, true),
    ];
    const votes = new Map<string, number>();
    let turn = 0;

    return async (picture: HTMLCanvasElement): Promise<string | null> => {
        const { data } = await (await getReader()).recognize(clean[turn++ % clean.length](picture));
        const plate = findPlate(data.text);
        if (!plate) return null;
        votes.set(plate, (votes.get(plate) ?? 0) + 1);
        const [first, second = 0] = [...votes.values()].sort((a, b) => b - a);
        return votes.get(plate) === first && first >= 2 && first > second ? plate : null;
    };
}
