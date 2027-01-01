import { Link } from '@inertiajs/react';

/** A plate that opens its visit. */
export function PlateLink({ id, plate }: { id: string; plate: string }) {
    return (
        <Link href={route('visits.show', id)} className="font-mono font-semibold tracking-wide underline-offset-4 hover:underline">
            {plate}
        </Link>
    );
}
