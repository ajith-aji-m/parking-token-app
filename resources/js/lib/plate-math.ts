/** The arithmetic behind the plate scanner. No browser parts, so it can be checked on its own. */

export type Pixels = { data: Uint8ClampedArray | Uint8Array; width: number; height: number }; // RGBA
export type Box = { x: number; y: number; w: number; h: number; score: number };
export type Reading = { plate: string; score: number };

export const SLOTS = 10; // characters the reader gives for each picture
const ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ_';
const CLASSES = ALPHABET.length;
const BLANK = CLASSES - 1;
/** The size of the picture of one line of a plate that the reader takes. */
export const LINE = { width: 240, height: 48 };

const STATES = 'AN AP AR AS BR CG CH DD DL DN GA GJ HP HR JH JK KA KL LA LD MH ML MN MP MZ NL OD OR PB PY RJ SK TG TN TR TS UA UK UP WB'.split(' ');
const DIGITS = [...'0123456789'].map((c) => ALPHABET.indexOf(c));
// Series letters never use I and O, because they look like 1 and 0.
const SERIES = [...'ABCDEFGHJKLMNPQRSTUVWXYZ'].map((c) => ALPHABET.indexOf(c));

// S = state, D = digit, L = series letter. Then the 22 BH 1234 AA series, for all states.
const SHAPES = [
    ...['LL', 'L', 'LLL'].map((series) => `SSDD${series}DDDD`),
    ...['LL', 'L'].map((s) => `SSD${s}DDDD`),
    'SSDLLLDDDD',
    'DDBHDDDDLL',
    'DDBHDDDDL',
].filter((shape) => shape.length <= SLOTS);

/** The part of the picture in the box, as the reader wants it. `tilt` is how far the plate drops for each pixel to the right. */
export function cut(image: Pixels, box: Box, tilt: number, out: Uint8Array, offset: number) {
    const { width: W, height: H } = LINE;
    const w = box.w * 1.04;
    const h = Math.max(box.h - Math.abs(tilt) * box.w, box.h * 0.3) * 1.06;
    const [cx, cy] = [box.x + box.w / 2, box.y + box.h / 2];
    // Average a few points for each pixel when the plate is bigger than what the reader takes.
    const nx = Math.min(4, Math.max(1, Math.round(w / W)));
    const ny = Math.min(4, Math.max(1, Math.round(h / H)));
    for (let y = 0; y < H; y++) {
        for (let x = 0; x < W; x++) {
            let [r, g, b] = [0, 0, 0];
            for (let j = 0; j < ny; j++) {
                for (let i = 0; i < nx; i++) {
                    const dx = ((x + (i + 0.5) / nx) / W - 0.5) * w;
                    const sx = Math.min(image.width - 1.001, Math.max(0, cx + dx - 0.5));
                    const sy = Math.min(image.height - 1.001, Math.max(0, cy + ((y + (j + 0.5) / ny) / H - 0.5) * h + dx * tilt - 0.5));
                    const [x0, y0] = [Math.floor(sx), Math.floor(sy)];
                    const [fx, fy] = [sx - x0, sy - y0];
                    const p = (y0 * image.width + x0) * 4;
                    const q = p + image.width * 4;
                    const [a0, a1, a2, a3] = [(1 - fx) * (1 - fy), fx * (1 - fy), (1 - fx) * fy, fx * fy];
                    const d = image.data;
                    r += d[p] * a0 + d[p + 4] * a1 + d[q] * a2 + d[q + 4] * a3;
                    g += d[p + 1] * a0 + d[p + 5] * a1 + d[q + 1] * a2 + d[q + 5] * a3;
                    b += d[p + 2] * a0 + d[p + 6] * a1 + d[q + 2] * a2 + d[q + 6] * a3;
                }
            }
            const o = offset + (y * W + x) * 3;
            const n = nx * ny;
            out[o] = r / n;
            out[o + 1] = g / n;
            out[o + 2] = b / n;
        }
    }
}

const top = (box: Box): Box => ({ ...box, h: box.h * 0.52 });
const bottom = (box: Box): Box => ({ ...box, y: box.y + box.h * 0.48, h: box.h * 0.52 });

const TILTS = [0, -0.08, 0.08, -0.17, 0.17, -0.28, 0.28];

/** Each way to look at a plate: straight or tilted, as one line or as two. */
export function views(box: Box): { tilt: number; parts: Box[] }[] {
    const shape = box.w / box.h;
    return TILTS.flatMap((tilt) => {
        const height = box.h - Math.abs(tilt) * box.w;
        if (height < box.h * 0.3) return [];
        const flat = box.w / height;
        const straight = { ...box, y: box.y + (box.h - height) / 2, h: height };
        const list: { tilt: number; parts: Box[] }[] = [];
        if (flat > 1.9) list.push({ tilt, parts: [box] });
        if (flat < 2.6 && shape < 2.6) list.push({ tilt, parts: [top(straight), bottom(straight)] });
        return list;
    });
}

/** Cut a part whose height already allows for the tilt. */
export function cutPart(image: Pixels, view: { tilt: number; parts: Box[] }, part: Box, out: Uint8Array, offset: number) {
    if (view.parts.length === 1) return cut(image, part, view.tilt, out, offset);
    cut(image, { ...part, y: part.y - (Math.abs(view.tilt) * part.w) / 2, h: part.h + Math.abs(view.tilt) * part.w }, view.tilt, out, offset);
}

const log = (p: number) => Math.log(Math.max(p, 1e-4));

/** Where 0-9, A-Z and a-z are in the reader's own list, in the order of ALPHABET. */
const letterOf = (c: number) => (c >= 1 && c <= 36 ? c - 1 : c >= 37 && c <= 62 ? c - 27 : -1);

/** Turns the reader's answer for one line, which has many steps for each character, into one place for each character. */
export function places(answer: Float32Array, steps: number, kinds: number, start: number): Float32Array {
    const found: Float32Array[] = [];
    let before = 0;
    for (let t = 0; t < steps; t++) {
        const at = start + t * kinds;
        let top = 0;
        for (let c = 1; c < kinds; c++) if (answer[at + c] > answer[at + top]) top = c;
        if (letterOf(top) >= 0) {
            if (top !== before) found.push(new Float32Array(CLASSES));
            const place = found[found.length - 1];
            for (let c = 1; c <= 62; c++) place[letterOf(c)] = Math.max(place[letterOf(c)], answer[at + c]);
        }
        before = top;
    }
    const line = new Float32Array(SLOTS * CLASSES);
    if (found.length > SLOTS) return line; // more text than a plate has
    for (let i = 0; i < SLOTS; i++) {
        if (found[i]) line.set(found[i], i * CLASSES);
        else line[i * CLASSES + BLANK] = 1;
    }
    return line;
}

/** The best plate the reader's answer allows. `lines` are the plate's one or two lines. The score is 0 to 1. */
export function decode(lines: Float32Array[]): Reading | null {
    let best: Reading | null = null;
    for (const shape of SHAPES) {
        const cuts =
            lines.length === 1
                ? [shape.length]
                : Array.from({ length: shape.length - 3 - 3 }, (_, i) => i + 3).filter((k) => shape.length - k >= 4 || shape[1] === 'D');
        for (const k of cuts) {
            const chance = (i: number, c: number) => (i < k ? lines[0][i * CLASSES + c] : lines[1][(i - k) * CLASSES + c]);
            let total = 0;
            let plate = '';
            const pick = (i: number, allowed: number[]) => {
                let winner = allowed[0];
                for (const c of allowed) if (chance(i, c) > chance(i, winner)) winner = c;
                total += log(chance(i, winner));
                plate += ALPHABET[winner];
            };
            let i = 0;
            if (shape[0] === 'S') {
                let state = STATES[0];
                let value = -Infinity;
                for (const s of STATES) {
                    const v = log(chance(0, ALPHABET.indexOf(s[0]))) + log(chance(1, ALPHABET.indexOf(s[1])));
                    if (v > value) [state, value] = [s, v];
                }
                if (shape[3] !== 'D' && state !== 'DL') continue; // only Delhi has one-digit districts
                total += value;
                plate = state;
                i = 2;
            }
            for (; i < shape.length; i++) {
                const c = shape[i];
                pick(i, c === 'D' ? DIGITS : c === 'L' ? SERIES : [ALPHABET.indexOf(c)]);
            }
            // The places after the plate must be empty.
            for (const [n, line] of lines.entries()) {
                for (let j = n === 0 ? k : shape.length - k; j < SLOTS; j++) total += log(line[j * CLASSES + BLANK]);
            }
            const score = Math.exp(total / shape.length);
            if (!best || score > best.score) best = { plate, score };
        }
    }
    return best;
}
