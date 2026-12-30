import { AdminPage } from '@/components/admin-page';
import { PageHeader } from '@/components/page-header';
import { RuleSummary } from '@/components/rule-summary';
import { Stat } from '@/components/stat';
import { Button } from '@/components/ui/button';
import { formatRupees } from '@/lib/format';
import { type Branch, type VehicleTypeWithRate } from '@/types';
import { Link } from '@inertiajs/react';
import { ArrowRightFromLine, ArrowRightToLine, Car, Clock, IndianRupee, Smartphone } from 'lucide-react';

type Stats = { inside: number; longStays: number; entries: number; exits: number; cash: number; upi: number };
type Attendant = { id: number; name: string; phone: string; active: boolean; collected_today: number; signed_in: boolean };

interface Props {
    branch: Branch;
    stats: Stats;
    attendants: Attendant[];
    vehicleTypes: VehicleTypeWithRate[];
}

export default function BranchShow({ branch, stats, attendants, vehicleTypes }: Props) {
    const subtitle = [branch.address, branch.active ? 'Open' : 'Closed', `Token prefix ${branch.token_prefix}`].filter(Boolean).join(' · ');

    return (
        <AdminPage
            title={branch.name}
            breadcrumbs={[
                { title: 'Branches', href: '/branches' },
                { title: branch.name, href: `/branches/${branch.id}` },
            ]}
        >
            <PageHeader
                title={branch.name}
                description={subtitle}
                actions={
                    <Button variant="outline" asChild>
                        <Link href={route('branches.edit', branch.id)}>Edit branch</Link>
                    </Button>
                }
            />

            <section aria-labelledby="today-heading" className="space-y-3">
                <h2 id="today-heading" className="text-base font-semibold">
                    Today
                </h2>
                <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                    <Stat label="Inside now" value={branch.capacity ? `${stats.inside} / ${branch.capacity}` : stats.inside} icon={Car} />
                    <Stat label="Entries" value={stats.entries} icon={ArrowRightToLine} />
                    <Stat label="Exits" value={stats.exits} icon={ArrowRightFromLine} />
                    <Stat label="Cash" value={formatRupees(stats.cash)} icon={IndianRupee} />
                    <Stat label="GPay / UPI" value={formatRupees(stats.upi)} icon={Smartphone} />
                    <Stat label={`Inside over ${branch.open_ticket_hours} h`} value={stats.longStays} icon={Clock} />
                </div>
            </section>

            <div className="grid gap-5 lg:grid-cols-2">
                <section aria-labelledby="attendants-heading" className="bg-card rounded-xl border">
                    <div className="flex items-center justify-between border-b px-4 py-3">
                        <h2 id="attendants-heading" className="font-semibold">
                            Attendants
                        </h2>
                        <div className="flex items-center">
                            <Button variant="link" size="sm" asChild>
                                <Link href={route('attendants.activity', { branch: branch.id })}>Activity</Link>
                            </Button>
                            <Button variant="link" size="sm" asChild>
                                <Link href={route('attendants.index', { branch: branch.id })}>Manage</Link>
                            </Button>
                        </div>
                    </div>
                    {attendants.length === 0 ? (
                        <p className="text-muted-foreground px-4 py-6 text-sm">No attendants at this branch yet.</p>
                    ) : (
                        <ul className="divide-y">
                            {attendants.map((a) => (
                                <li key={a.id} className="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                    <div className="min-w-0">
                                        <div className="truncate font-medium">{a.name}</div>
                                        <div className="text-muted-foreground text-xs tabular-nums">
                                            {a.phone}
                                            {!a.active && ' · Switched off'}
                                        </div>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-3">
                                        <span className="tabular-nums">{formatRupees(a.collected_today)}</span>
                                        <span className="text-muted-foreground flex items-center gap-1.5 text-xs">
                                            <span className={`size-2 rounded-full ${a.signed_in ? 'bg-green-500' : 'bg-muted-foreground/40'}`} />
                                            {a.signed_in ? 'Signed in' : 'Signed out'}
                                        </span>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="rates-heading" className="bg-card rounded-xl border">
                    <div className="flex items-center justify-between border-b px-4 py-3">
                        <h2 id="rates-heading" className="font-semibold">
                            Rates
                        </h2>
                        <Button variant="link" size="sm" asChild>
                            <Link href={route('rates.index', { branch: branch.id })}>Edit rates</Link>
                        </Button>
                    </div>
                    <ul className="divide-y">
                        {vehicleTypes.map((t) => (
                            <li key={t.id} className="px-4 py-3">
                                <div className="text-sm font-medium">
                                    {t.name}
                                    {!t.active && <span className="text-muted-foreground font-normal"> · switched off</span>}
                                </div>
                                <RuleSummary type={t} />
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </AdminPage>
    );
}
