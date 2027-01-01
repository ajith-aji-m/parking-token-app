/** A plate that looks like the one on the vehicle, so it is quick to compare. White in dark mode too. */
export function NumberPlate({ plate }: { plate: string }) {
    return (
        <span className="inline-flex items-stretch overflow-hidden rounded-lg border-2 border-black bg-white font-mono text-xl font-bold text-black">
            <span aria-hidden="true" className="bg-plate-band flex items-end px-1 pb-1 font-sans text-[10px] text-white">
                IND
            </span>
            <span className="px-3 py-1.5">{plate}</span>
        </span>
    );
}

/** The torn line across a paper ticket. */
export function TicketCut() {
    return (
        <div aria-hidden="true" className="relative h-5">
            <span className="bg-background absolute -left-2.5 size-5 rounded-full" />
            <span className="bg-background absolute -right-2.5 size-5 rounded-full" />
            <span className="absolute inset-x-5 top-2.5 border-t-2 border-dashed" />
        </div>
    );
}
