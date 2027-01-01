@php
    $rupees = fn ($n) => '₹'.\Illuminate\Support\Number::format((float) $n, precision: 2, locale: 'en_IN');
    $name = fn ($p) => $range->by === 'month' ? \Illuminate\Support\Carbon::createFromFormat('!Y-m', $p)->format('M Y') : \Illuminate\Support\Carbon::parse($p)->format('D, j M Y');
    $hour = fn ($h) => now()->setTime($h, 0)->format('g a');
    $entries = array_sum($hours);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Parking report</title>
    <style>
        @page { margin: 36px 36px 48px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #111; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        h2 { font-size: 11px; margin: 18px 0 6px; }
        p { margin: 0; color: #555; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px 6px; border-bottom: 1px solid #ddd; text-align: left; }
        th { color: #555; font-weight: normal; }
        .n { text-align: right; }
        .total td { font-weight: bold; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <h1>{{ $business }}</h1>
    <p>{{ $branch }}, {{ \Illuminate\Support\Carbon::parse($range->from())->format('j M Y') }} to {{ \Illuminate\Support\Carbon::parse($range->to())->format('j M Y') }}</p>
    <p>Made on {{ $madeAt->format('j M Y, g:i a') }}</p>

    <h2>Collected by branch</h2>
    <table>
        <thead><tr><th>Branch</th><th class="n">Payments</th><th class="n">Cash</th><th class="n">UPI and online</th><th class="n">Total</th></tr></thead>
        <tbody>
            @forelse ($branches as $b)
                <tr><td>{{ $b['branch'] }}</td><td class="n">{{ $b['payments'] }}</td><td class="n">{{ $rupees($b['cash']) }}</td><td class="n">{{ $rupees($b['upi']) }}</td><td class="n">{{ $rupees($b['total']) }}</td></tr>
            @empty
                <tr><td colspan="5">Nothing was collected in this time.</td></tr>
            @endforelse
            @if ($branches->count() > 1)
                <tr class="total"><td>All branches</td><td class="n">{{ $branches->sum('payments') }}</td><td class="n">{{ $rupees($branches->sum('cash')) }}</td><td class="n">{{ $rupees($branches->sum('upi')) }}</td><td class="n">{{ $rupees($branches->sum('total')) }}</td></tr>
            @endif
        </tbody>
    </table>

    @if ($rows->isNotEmpty())
        <h2>Collected by {{ $range->by }} and branch</h2>
        <table>
            <thead><tr><th>{{ ucfirst($range->by) }}</th><th>Branch</th><th class="n">Payments</th><th class="n">Cash</th><th class="n">UPI and online</th><th class="n">Total</th></tr></thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr><td>{{ $name($r->period) }}</td><td>{{ $r->branch }}</td><td class="n">{{ $r->payments }}</td><td class="n">{{ $rupees($r->cash) }}</td><td class="n">{{ $rupees($r->upi) }}</td><td class="n">{{ $rupees($r->total) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Busiest hours</h2>
    @if ($entries === 0)
        <p>No vehicles came in during this time.</p>
    @else
        <table>
            <thead><tr><th>Hour</th><th class="n">Vehicles that came in</th><th class="n">Share</th></tr></thead>
            <tbody>
                @foreach (collect($hours)->filter()->sortDesc()->take(8) as $h => $n)
                    <tr><td>{{ $hour($h) }} to {{ $hour(($h + 1) % 24) }}</td><td class="n">{{ $n }}</td><td class="n">{{ round($n / $entries * 100) }}%</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Long stays</h2>
    @if ($longStays->isEmpty())
        <p>No vehicle that came in during this time stayed past its branch's limit.</p>
    @else
        <table>
            <thead><tr><th>Plate</th><th>Branch</th><th>Time in</th><th>Status</th><th class="n">Stayed</th><th class="n">Limit</th><th class="n">Fee</th></tr></thead>
            <tbody>
                @foreach ($longStays->take(50) as $v)
                    <tr>
                        <td>{{ $v['plate'] }}</td><td>{{ $v['branch'] }}</td><td>{{ $v['entry_at']->copy()->tz($v['timezone'])->format('j M Y, g:i a') }}</td><td>{{ $statuses[$v['status']->value] }}</td>
                        <td class="n">{{ round($v['minutes'] / 60, 1) }} h</td><td class="n">{{ $v['open_ticket_hours'] }} h</td><td class="n">{{ $v['fee'] === null ? '–' : $rupees($v['fee']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($longStays->count() > 50)
            <p>The 50 longest are shown. The Excel file has more.</p>
        @endif
    @endif
</body>
</html>
