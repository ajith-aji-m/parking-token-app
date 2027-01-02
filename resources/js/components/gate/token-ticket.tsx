import { NumberPlate, TicketCut } from '@/components/gate/number-plate';
import { Button } from '@/components/ui/button';
import { formatClock } from '@/lib/format';
import { type Issued } from '@/lib/gate';
import { QRCodeSVG } from 'qrcode.react';

/** The token as a ticket, for the driver to scan or to send as an SMS from this phone. */
export function TokenTicket({ ticket, timezone, onDone }: { ticket: Issued; timezone: string; onDone: () => void }) {
    const sms = `Parking token ${ticket.token} for ${ticket.plate}. See the fee and pay: ${ticket.link}`;

    return (
        <div className="space-y-4">
            <section className="bg-card pt-ticket overflow-hidden rounded-3xl shadow-lg">
                <p className="bg-primary text-primary-foreground flex justify-between px-5 py-3 text-sm font-semibold">
                    <span className="flex items-center gap-2">
                        <svg
                            viewBox="0 0 24 24"
                            aria-hidden="true"
                            className="size-5"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="3"
                            strokeLinecap="round"
                            strokeLinejoin="round"
                        >
                            <path className="pt-draw" d="M5 12.5l4.5 4.5L19 7.5" />
                        </svg>
                        {ticket.saved ? 'Entry saved' : 'Kept on this phone'}
                    </span>
                    <span>Parking token</span>
                </p>
                <div className="flex items-center gap-4 p-5 pb-3">
                    {/* Always dark on white, or cameras can't read it in dark mode. */}
                    <div className="shrink-0 rounded-lg bg-white p-2">
                        <QRCodeSVG value={ticket.link} size={144} title="Ticket QR" />
                    </div>
                    <div className="min-w-0">
                        <p className="text-muted-foreground text-sm">Token</p>
                        <p className="text-2xl font-bold break-words">{ticket.token}</p>
                        <p className="text-muted-foreground text-sm">
                            {ticket.type}
                            <br />
                            in {formatClock(ticket.at, timezone)}
                        </p>
                    </div>
                </div>
                <TicketCut />
                <div className="space-y-3 px-5 pt-1 pb-5 text-center">
                    <NumberPlate plate={ticket.plate} />
                    <p className="text-muted-foreground text-sm">
                        {ticket.saved
                            ? 'The driver scans this to see the time and pay.'
                            : 'It will be sent when the connection is back. The QR works after that.'}
                    </p>
                </div>
            </section>
            <div className="grid grid-cols-2 gap-3">
                <Button asChild variant="outline" className="h-14 rounded-2xl text-base">
                    <a href={`sms:?&body=${encodeURIComponent(sms)}`}>Send SMS</a>
                </Button>
                <Button asChild variant="outline" className="h-14 rounded-2xl text-base">
                    <a href={ticket.link} target="_blank" rel="noreferrer">
                        Open ticket
                    </a>
                </Button>
            </div>
            <Button className="h-15 w-full rounded-2xl text-lg font-bold" onClick={onDone}>
                Done, next vehicle
            </Button>
        </div>
    );
}
