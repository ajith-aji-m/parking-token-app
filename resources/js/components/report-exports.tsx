import { Button } from '@/components/ui/button';
import { formatMonth, formatShortDay } from '@/lib/format';
import { router } from '@inertiajs/react';
import { Download, FileSpreadsheet, FileText, LoaderCircle } from 'lucide-react';
import { useEffect, useState } from 'react';

export type ReportExport = {
    id: string;
    format: 'xlsx' | 'pdf';
    by: 'day' | 'month';
    from: string;
    to: string;
    status: 'pending' | 'ready' | 'failed';
    lot: { name: string } | null;
};

interface Props {
    exports: ReportExport[];
    /** The filters of the report on screen, so the file has the same numbers. */
    filters: { branch: number | null; by: string; from: string; to: string };
}

/** Makes an Excel or PDF file of the report and lists the last few, ready to download. */
export function ReportExports({ exports, filters }: Props) {
    const [sending, setSending] = useState(false);
    const waiting = exports.some((e) => e.status === 'pending');

    useEffect(() => {
        if (!waiting) return;
        const timer = setInterval(() => router.reload({ only: ['exports'] }), 2000);
        return () => clearInterval(timer);
    }, [waiting]);

    const make = (format: ReportExport['format']) =>
        router.post(
            route('reports.exports.store'),
            { ...filters, format },
            { preserveScroll: true, preserveState: true, onStart: () => setSending(true), onFinish: () => setSending(false) },
        );
    const day = (e: ReportExport, date: string) => (e.by === 'month' ? formatMonth(date.slice(0, 7)) : formatShortDay(date));

    return (
        <section aria-labelledby="exports-heading" className="bg-card rounded-xl border p-4">
            <div className="flex flex-wrap items-center gap-3">
                <h2 id="exports-heading" className="mr-auto text-base font-semibold">
                    Download this report
                </h2>
                <Button variant="outline" disabled={sending} onClick={() => make('xlsx')}>
                    <FileSpreadsheet /> Excel
                </Button>
                <Button variant="outline" disabled={sending} onClick={() => make('pdf')}>
                    <FileText /> PDF
                </Button>
            </div>
            {exports.length > 0 && (
                <ul className="mt-3 divide-y border-t text-sm" aria-live="polite">
                    {exports.map((e) => (
                        <li key={e.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2.5">
                            <span className="mr-auto">
                                {e.format === 'pdf' ? 'PDF' : 'Excel'}, {day(e, e.from)} to {day(e, e.to)}
                                <span className="text-muted-foreground"> · {e.lot?.name ?? 'All branches'}</span>
                            </span>
                            {e.status === 'pending' && (
                                <span className="text-muted-foreground flex items-center gap-2">
                                    <LoaderCircle className="size-4 animate-spin" /> Being made
                                </span>
                            )}
                            {e.status === 'failed' && <span className="text-destructive">Could not be made. Try again.</span>}
                            {e.status === 'ready' && (
                                <a href={route('reports.exports.download', e.id)} className="flex items-center gap-1.5 font-medium underline">
                                    <Download className="size-4" /> Download
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
