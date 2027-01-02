import { ParkingMark } from './parking-mark';

export default function AppLogo() {
    return (
        <>
            {/* Wrapped, because the sidebar shrinks a bare svg to icon size. */}
            <span className="flex size-8 shrink-0">
                <ParkingMark className="size-8" />
            </span>
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-none font-semibold">Parking Token</span>
            </div>
        </>
    );
}
