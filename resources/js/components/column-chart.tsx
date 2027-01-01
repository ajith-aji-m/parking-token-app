import { cn } from '@/lib/utils';
import { type KeyboardEvent, useState } from 'react';

export type ChartSeries = { label: string; color: string };
export type ChartPoint = { key: string; label: string; title: string; values: number[] };

interface Props {
    /** What the chart shows, for screen readers. */
    label: string;
    series: ChartSeries[];
    points: ChartPoint[];
    format: (value: number) => string;
}

/** Rounds the top of the scale up to 1, 2, 2.5 or 5 times a power of ten, in four equal steps. */
function ticksFor(max: number): number[] {
    const raw = Math.max(max, 1) / 4;
    const power = 10 ** Math.floor(Math.log10(raw));
    const step = Math.max(1, [1, 2, 2.5, 5, 10].map((n) => n * power).find((n) => n >= raw)!);
    const whole = Math.ceil(step);
    return Array.from({ length: Math.ceil(Math.max(max, 1) / whole) + 1 }, (_, i) => i * whole);
}

/** Stacked columns. Hover, or focus the chart and use the arrow keys, to read one column. */
export function ColumnChart({ label, series, points, format }: Props) {
    const [active, setActive] = useState<number | null>(null);
    const ticks = ticksFor(Math.max(0, ...points.map((p) => p.values.reduce((a, b) => a + b, 0))));
    const top = ticks[ticks.length - 1];
    const every = Math.ceil(points.length / 8);
    const point = active === null ? undefined : points[active];

    const move = (e: KeyboardEvent) => {
        const step = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
        if (e.key === 'Escape') setActive(null);
        if (!step) return;
        e.preventDefault();
        setActive((i) => Math.min(points.length - 1, Math.max(0, i === null ? 0 : i + step)));
    };

    return (
        <div>
            {series.length > 1 && (
                <ul className="mb-4 flex flex-wrap gap-4 text-sm">
                    {series.map((s) => (
                        <li key={s.label} className="flex items-center gap-2">
                            <span className="size-3 rounded-sm" style={{ background: s.color }} />
                            {s.label}
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex gap-2 pt-2">
                <div className="text-muted-foreground relative h-56 w-14 shrink-0 text-right text-xs tabular-nums" aria-hidden>
                    {ticks.map((t) => (
                        <span key={t} className="absolute right-0 translate-y-1/2" style={{ bottom: `${(t / top) * 100}%` }}>
                            {format(t)}
                        </span>
                    ))}
                </div>
                <div className="min-w-0 flex-1">
                    <div
                        role="group"
                        aria-label={`${label}. Use the arrow keys to read each column.`}
                        tabIndex={0}
                        onKeyDown={move}
                        onFocus={(e) => e.target.matches(':focus-visible') && setActive((i) => i ?? 0)}
                        onBlur={() => setActive(null)}
                        onPointerLeave={() => setActive(null)}
                        className="focus-visible:ring-ring relative h-56 rounded-sm outline-none focus-visible:ring-2"
                    >
                        {ticks.map((t) => (
                            <div key={t} className="border-border absolute inset-x-0 border-t" style={{ bottom: `${(t / top) * 100}%` }} />
                        ))}
                        <div className="absolute inset-0 flex">
                            {points.map((p, i) => (
                                <div
                                    key={p.key}
                                    onPointerEnter={() => setActive(i)}
                                    onPointerDown={() => setActive(i)}
                                    className={cn(
                                        'flex h-full min-w-0 flex-1 flex-col-reverse items-center gap-0.5 px-px',
                                        i === active && 'bg-accent',
                                    )}
                                >
                                    {p.values.map(
                                        (v, s) =>
                                            v > 0 && (
                                                <div
                                                    key={series[s].label}
                                                    className={cn('w-full max-w-6', p.values.slice(s + 1).every((next) => !next) && 'rounded-t')}
                                                    style={{ height: `${(v / top) * 100}%`, background: series[s].color }}
                                                />
                                            ),
                                    )}
                                </div>
                            ))}
                        </div>
                        {point && active !== null && (
                            <div
                                role="status"
                                className="bg-popover text-popover-foreground pointer-events-none absolute top-0 z-10 rounded-md border px-3 py-2 text-xs whitespace-nowrap shadow-md"
                                style={
                                    active < points.length / 2
                                        ? { left: `${((active + 1) / points.length) * 100}%` }
                                        : { right: `${(1 - active / points.length) * 100}%` }
                                }
                            >
                                <div className="text-muted-foreground mb-1">{point.title}</div>
                                {series.map((s, i) => (
                                    <div key={s.label} className="flex items-center gap-2">
                                        <span className="h-0.5 w-3" style={{ background: s.color }} />
                                        <strong className="tabular-nums">{format(point.values[i])}</strong>
                                        <span className="text-muted-foreground">{s.label}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                    <div className="text-muted-foreground mt-2 flex h-4 text-xs" aria-hidden>
                        {points.map((p, i) => (
                            <span key={p.key} className="relative min-w-0 flex-1">
                                {i % every === 0 && (
                                    <span
                                        className={cn(
                                            'absolute whitespace-nowrap',
                                            every > 1 ? 'left-0' : 'left-1/2 -translate-x-1/2',
                                            points.length > 4 && (i / every) % 2 && 'max-sm:hidden',
                                        )}
                                    >
                                        {p.label}
                                    </span>
                                )}
                            </span>
                        ))}
                    </div>
                </div>
            </div>
        </div>
    );
}
