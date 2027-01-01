import { ScanLine } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const INSET = 24; // px between the box and the frame the plate or code goes in

/** What is inside the frame on screen, as a picture big enough to read. */
function snapshot(video: HTMLVideoElement): HTMLCanvasElement {
    // The video fills the box and is cut at the edges (object-cover), so work out which part shows.
    const { clientWidth: w, clientHeight: h } = video;
    const scale = Math.max(w / video.videoWidth, h / video.videoHeight);
    const width = (w - 2 * INSET) / scale;
    const height = (h - 2 * INSET) / scale;
    const canvas = document.createElement('canvas');
    canvas.width = 900;
    canvas.height = Math.round((900 * height) / width);
    const context = canvas.getContext('2d')!;
    context.filter = 'grayscale(1) contrast(1.3)';
    context.drawImage(video, (video.videoWidth - width) / 2, (video.videoHeight - height) / 2, width, height, 0, 0, canvas.width, canvas.height);
    return canvas;
}

/**
 * Tap to open the camera. Each picture goes to `onFrame` until it returns true.
 * Pictures stay on the phone.
 */
export function CameraBox({ label, hint, onFrame }: { label: string; hint: string; onFrame: (picture: HTMLCanvasElement) => Promise<boolean> }) {
    const [on, setOn] = useState(false);
    const [problem, setProblem] = useState('');
    const [slow, setSlow] = useState(false);
    const video = useRef<HTMLVideoElement>(null);
    const frame = useRef(onFrame);
    useEffect(() => {
        frame.current = onFrame;
    });

    useEffect(() => {
        if (!on) return;
        let stopped = false;
        let stream: MediaStream | null = null;
        const timer = setTimeout(() => setSlow(true), 12_000);

        (async () => {
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } },
                });
            } catch (e) {
                const blocked = e instanceof DOMException && e.name === 'NotAllowedError';
                setProblem(
                    blocked
                        ? 'The camera is blocked. Allow it in the browser settings, or type it below.'
                        : 'The camera did not open. Type it below.',
                );
                return setOn(false);
            }
            if (stopped || !video.current) return stream.getTracks().forEach((t) => t.stop());
            video.current.srcObject = stream;
            try {
                await video.current.play();
                while (!stopped) {
                    if (await frame.current(snapshot(video.current))) {
                        navigator.vibrate?.(80);
                        break;
                    }
                    await new Promise((done) => setTimeout(done, 150));
                }
            } catch {
                if (!stopped) setProblem('Scanning did not start. Check the connection and tap to try again, or type it below.');
            }
            if (!stopped) setOn(false);
        })();

        return () => {
            stopped = true;
            clearTimeout(timer);
            stream?.getTracks().forEach((t) => t.stop());
        };
    }, [on]);

    return (
        <button
            type="button"
            onClick={() => {
                setProblem('');
                setSlow(false);
                setOn(!on);
            }}
            aria-label={on ? 'Stop the camera' : label}
            className="focus-visible:ring-ring relative flex h-52 w-full flex-col items-center justify-center gap-3 overflow-hidden rounded-3xl bg-black px-10 text-center text-white outline-none focus-visible:ring-4"
        >
            {on && <video ref={video} playsInline muted className="absolute inset-0 size-full object-cover" />}
            {[
                'top-6 left-6 border-t-4 border-l-4 rounded-tl-lg',
                'top-6 right-6 border-t-4 border-r-4 rounded-tr-lg',
                'bottom-6 left-6 border-b-4 border-l-4 rounded-bl-lg',
                'right-6 bottom-6 border-r-4 border-b-4 rounded-br-lg',
            ].map((corner) => (
                <span key={corner} aria-hidden="true" className={`border-brand-yellow absolute size-8 ${corner}`} />
            ))}
            {on ? (
                <span className="absolute bottom-3 rounded-full bg-black/70 px-3 py-1 text-sm" role="status">
                    {slow ? 'Hard to read? Move closer, or type it below' : hint}
                </span>
            ) : (
                <>
                    <ScanLine aria-hidden="true" className="text-brand-yellow size-9" />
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
