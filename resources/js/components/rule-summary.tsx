import { formatRupees } from '@/lib/format';
import { type VehicleTypeWithRate } from '@/types';

export function RuleSummary({ type }: { type: VehicleTypeWithRate }) {
    const r = type.current_rate_rule;
    if (!r) return <p className="text-muted-foreground text-sm">No rate set yet. Attendants can't price an exit until you add one.</p>;
    if (r.rule_type === 'per_day') return <p className="text-sm">{formatRupees(r.day_fee)} per day</p>;

    return (
        <p className="text-sm">
            {formatRupees(r.first_fee)} for the first {r.first_minutes / 60} h, then {formatRupees(r.per_hour_fee)} an hour
            {r.daily_cap ? `, up to ${formatRupees(r.daily_cap)} a day` : ''}
            {r.grace_minutes ? ` · ${r.grace_minutes} min free` : ''}
        </p>
    );
}
