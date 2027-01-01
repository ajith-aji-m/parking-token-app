@php
    use App\Enums\VisitStatus;

    $rupees = fn ($n) => '₹'.\Illuminate\Support\Number::format((float) $n, maxPrecision: 2, locale: 'en_IN');
    $time = fn ($at) => $at->copy()->tz($visit->lot->timezone)->format('j M, g:i a');
    $length = fn (int $m) => trim((intdiv($m, 60) ? intdiv($m, 60).' h ' : '').($m % 60 || $m < 60 ? ($m % 60).' min' : ''));
    $inside = $visit?->status === VisitStatus::Inside;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($inside || ! $visit)
        <meta http-equiv="refresh" content="60">
    @endif
    <title>{{ $visit ? "Parking ticket {$visit->token_no}" : 'Parking ticket' }}</title>
    @vite('resources/css/app.css')
</head>
<body class="bg-background text-foreground min-h-screen font-sans antialiased">
    <main class="mx-auto max-w-md space-y-4 p-4">
        @if (! $visit)
            <section class="bg-card mt-8 rounded-xl border p-6 text-center">
                <h1 class="text-lg font-semibold">This ticket isn't here yet</h1>
                <p class="text-muted-foreground mt-2 text-sm">If you just got it, wait a minute: this page checks again by itself. Otherwise, show your slip to the attendant.</p>
            </section>
        @else
            <header class="bg-brand-teal rounded-xl p-4 text-white">
                <p class="text-sm opacity-90">{{ $visit->lot->organisation->name }}</p>
                <h1 class="text-lg font-semibold">{{ $visit->lot->name }}</h1>
                @if ($visit->lot->address)
                    <p class="text-sm opacity-90">{{ $visit->lot->address }}</p>
                @endif
            </header>

            <section class="bg-card rounded-xl border p-4">
                @if ($inside)
                    @if ($cost['fee'] === null)
                        <p class="text-lg font-semibold">Ask the attendant for the fee</p>
                    @else
                        <p class="text-muted-foreground text-sm">Amount due now</p>
                        <p class="text-5xl font-semibold">{{ $rupees($cost['fee']) }}</p>
                    @endif
                    <p class="mt-2 text-sm">Parked for {{ $length($cost['minutes']) }}</p>
                    @if (count($cost['lines']) > 1 || $cost['fee'] === 0.0)
                        <dl class="mt-4 space-y-1 border-t pt-3 text-sm">
                            @foreach ($cost['lines'] as $line)
                                <div class="flex justify-between gap-4">
                                    <dt class="text-muted-foreground">{{ $line['label'] }}</dt>
                                    <dd class="tabular-nums">{{ $line['amount'] < 0 ? '−'.$rupees(-$line['amount']) : $rupees($line['amount']) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                    <p class="text-muted-foreground mt-4 text-xs">Pay the attendant when you leave. The amount grows the longer you stay, and this page updates every minute.</p>
                @elseif ($visit->status === VisitStatus::Exited)
                    <p class="text-muted-foreground text-sm">Left, and paid</p>
                    <p class="text-5xl font-semibold">{{ $rupees($visit->fee) }}</p>
                    <p class="mt-2 text-sm">Parked for {{ $length($visit->minutes) }}</p>
                @else
                    <p class="text-lg font-semibold">This ticket is closed</p>
                    <p class="text-muted-foreground mt-1 text-sm">Nothing is due on it. If your vehicle is still inside, show your slip to the attendant.</p>
                @endif
            </section>

            <section class="bg-card rounded-xl border p-4">
                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div><dt class="text-muted-foreground text-xs">Plate</dt><dd class="font-mono font-semibold">{{ $visit->plate }}</dd></div>
                    <div><dt class="text-muted-foreground text-xs">Token</dt><dd class="font-semibold">{{ $visit->token_no }}</dd></div>
                    <div><dt class="text-muted-foreground text-xs">Vehicle</dt><dd>{{ $visit->vehicleType->name }}</dd></div>
                    <div><dt class="text-muted-foreground text-xs">Time in</dt><dd>{{ $time($visit->entry_at) }}</dd></div>
                    @if ($visit->exit_at)
                        <div><dt class="text-muted-foreground text-xs">Time out</dt><dd>{{ $time($visit->exit_at) }}</dd></div>
                    @endif
                </dl>
            </section>
        @endif
    </main>
</body>
</html>
