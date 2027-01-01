/** The page's side of the plate scanner. The work is in plate-worker.ts. */

import { type Seen } from './plate-worker';
import workerUrl from './plate-worker?worker&url';

type Reply = { id?: number; seen?: Seen; error?: string; progress?: number };

let worker: Worker | null = null;
let count = 0;
const waiting = new Map<number, { resolve: (seen: Seen) => void; reject: (error: Error) => void }>();
let onProgress: (part: number) => void = () => {};

function ask(frame?: ImageBitmap): Promise<Seen> {
    if (!worker) {
        // Through a blob, so it takes this page's headers and also starts from the Vite dev server.
        const start = `import ${JSON.stringify(new URL(workerUrl, location.href).href)}`;
        worker = new Worker(URL.createObjectURL(new Blob([start], { type: 'text/javascript' })), { type: 'module' });
        const fail = (message: string) => {
            waiting.forEach((w) => w.reject(new Error(message)));
            waiting.clear();
        };
        worker.onerror = (e) => {
            fail(e.message);
            worker = null;
        };
        worker.onmessage = ({ data }: MessageEvent<Reply>) => {
            if (data.progress !== undefined) return onProgress(data.progress);
            const asked = waiting.get(data.id!);
            waiting.delete(data.id!);
            if (data.seen) asked?.resolve(data.seen);
            else asked?.reject(new Error(data.error));
        };
    }
    const id = ++count;
    return new Promise((resolve, reject) => {
        waiting.set(id, { resolve, reject });
        worker!.postMessage({ id, base: location.origin, frame }, frame ? [frame] : []);
    });
}

/** Get the scanner ready: about 19 MB the first time, then kept on the phone. */
export async function preparePlates(progress: (part: number) => void = () => {}) {
    onProgress = progress;
    await ask();
    progress(1);
}

/** Reads pictures until two agree on a plate, so one blurred picture can't decide. */
export function plateScanner() {
    const votes = new Map<string, number>();

    return async (frame: ImageBitmap): Promise<{ box: Seen['box']; plate: string | null; photo?: Blob }> => {
        const { box, reading, photo } = await ask(frame);
        if (!reading || !photo) return { box, plate: null };
        votes.set(reading.plate, (votes.get(reading.plate) ?? 0) + 1);
        const [first, second = 0] = [...votes.values()].sort((a, b) => b - a);
        return { box, photo, plate: votes.get(reading.plate) === first && first >= 2 && first > second ? reading.plate : null };
    };
}
