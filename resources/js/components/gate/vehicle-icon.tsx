import { Bike, Car, CarTaxiFront, Truck } from 'lucide-react';

/** Branches name their own vehicle types, so this goes by the words in the name. */
export function VehicleIcon({ name, className }: { name: string; className?: string }) {
    const Icon = /bike|cycle|scooter|two/i.test(name)
        ? Bike
        : /auto|taxi|rick/i.test(name)
          ? CarTaxiFront
          : /heavy|truck|lorry|bus|van/i.test(name)
            ? Truck
            : Car;
    return <Icon aria-hidden="true" className={className} />;
}
