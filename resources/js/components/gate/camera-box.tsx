import { cn } from '@/lib/utils';
import { ScanLine } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

/** What was noticed in a picture: where, in parts of its width and height, and if that ends the scan. */
export type Look = { done: boolean; box?: { x: number; y: number; w: number; h: number } | null };

/** What the attendant sees of the camera. The video fills the box and is cut at the edges (object-cover). */
function visible(video: HTMLVideoElement): Promise<ImageBitmap> {
    const { clientWidth, clientHeight, videoWidth, videoHeight } = video;
    const scale = Math.max(clientWidth / videoWidth, clientHeight / videoHeight);
    const [w, h] = [Math.floor(clientWidth / scale), Math.floor(clientHeight / scale)];
    return createImageBitmap(video, Math.floor((videoWidth - w) / 2), Math.floor((videoHeight - h) / 2), w, h);
}

/** The camera. While `on`, each picture goes to `onFrame` until it is done. Pictures stay on the phone. */
export function CameraBox({
    on,
    setOn,
    label,
    hint,
    onFrame,
}: {
    on: boolean;
    setOn: (on: boolean) => void;
    label: string;
    hint: string;
    onFrame: (picture: ImageBitmap) => Promise<Look>;
}) {
    const [problem, setProblem] = useState('');
    const [box, setBox] = useState<Look['box']>(null);
    const video = useRef<HTMLVideoElement>(null);
    const latest = useRef({ onFrame, setOn });
    useEffect(() => {
        latest.current = { onFrame, setOn };
    });

    useEffect(() => {
        if (!on) return;
        let stopped = false;
        let stream: MediaStream | null = null;
        setProblem('');
        setBox(null);

        (async () => {
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } },
                });
            } catch (e) {
                if (stopped) return;
                const blocked = e instanceof DOMException && e.name === 'NotAllowedError';
                setProblem(
                    blocked
                        ? 'The camera is blocked. Allow it in the browser settings, or type it below.'
                        : 'The camera did not open. Type it below.',
                );
                return latest.current.setOn(false);
            }
            if (stopped || !video.current) return stream.getTracks().forEach((t) => t.stop());
            video.current.srcObject = stream;
            try {
                await video.current.play();
                while (!stopped) {
                    const picture = await visible(video.current);
                    const { width, height } = picture;
                    const look = await latest.current.onFrame(picture);
                    if (stopped) return;
                    setBox(look.box && { x: look.box.x / width, y: look.box.y / height, w: look.box.w / width, h: look.box.h / height });
                    if (look.done) {
                        navigator.vibrate?.(80);
                        break;
                    }
                    await new Promise(requestAnimationFrame);
                }
            } catch {
                if (!stopped) setProblem('The scanner did not start. Check the connection and tap to try again, or type it below.');
            }
            if (!stopped) latest.current.setOn(false);
        })();

        return () => {
            stopped = true;
            stream?.getTracks().forEach((t) => t.stop());
        };
    }, [on]);

    return (
        <button
            type="button"
            onClick={() => setOn(!on)}
            aria-label={on ? 'Stop the camera' : label}
            className={cn(
                'focus-visible:ring-ring relative flex w-full flex-col items-center justify-center gap-2 overflow-hidden rounded-3xl bg-black px-6 text-center text-white outline-none focus-visible:ring-4',
                on ? 'h-[50svh] min-h-64' : 'h-32',
            )}
        >
            {on ? (
                <>
                    <video ref={video} playsInline muted className="absolute inset-0 size-full object-cover" />
                    {box && (
                        <span
                            aria-hidden="true"
                            className="border-brand-yellow absolute rounded-md border-3"
                            style={{ left: `${box.x * 100}%`, top: `${box.y * 100}%`, width: `${box.w * 100}%`, height: `${box.h * 100}%` }}
                        />
                    )}
                    <span className="absolute bottom-3 rounded-full bg-black/70 px-3 py-1 text-sm" role="status">
                        {hint}
                    </span>
                </>
            ) : (
                <>
                    <ScanLine aria-hidden="true" className="text-brand-yellow size-8" />
                    <span className="text-lg font-semibold">{label}</span>
                    {problem && (
                        <span role="alert" className="text-sm">
                            {problem}
                        </span>
                    )}
                </>
            )}
        </button>
    );
}
