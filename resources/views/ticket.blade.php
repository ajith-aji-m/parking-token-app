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
        <noscript><meta http-equiv="refresh" content="60"></noscript>
    @endif
    <title>{{ $visit ? "Parking ticket {$visit->token_no}" : 'Parking ticket' }}</title>
    <meta name="theme-color" content="#4b3bdb">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=sora:400,500,600,700,800|jetbrains-mono:700,800&display=swap" rel="stylesheet" />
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
            <header class="bg-brand-iris pt-view rounded-xl p-4 text-white">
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
                    @elseif ($cost['paid'] > 0 && $cost['due'] <= 0)
                        <p class="text-muted-foreground text-sm">Paid</p>
                        <p class="text-5xl font-semibold">{{ $rupees($cost['paid']) }}</p>
                    @else
                        <p class="text-muted-foreground text-sm">Amount due now</p>
                        <p class="text-5xl font-semibold">{{ $rupees($cost['due']) }}</p>
                        @if ($cost['paid'] > 0)
                            <p class="text-muted-foreground mt-1 text-sm">{{ $rupees($cost['fee']) }} in all, {{ $rupees($cost['paid']) }} already paid</p>
                        @endif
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
                    @if ($canPay)
                        <button id="pay" type="button" class="bg-primary text-primary-foreground mt-4 w-full rounded-lg px-4 py-3 font-semibold disabled:opacity-60">Pay {{ $rupees($cost['due']) }} by UPI</button>
                    @endif
                    <p id="pay-message" role="status" class="mt-3 text-sm empty:hidden"></p>
                    <p class="text-muted-foreground mt-4 text-xs">
                        @if ($cost['paid'] > 0 && $cost['due'] <= 0)
                            Show this page at the exit. If you stay longer, there may be more to pay.
                        @else
                            {{ $canPay ? 'Pay here just before you leave, or pay the attendant.' : 'Pay the attendant when you leave.' }} The amount grows the longer you stay, and this page updates every minute.
                        @endif
                    </p>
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
    @if ($inside || ! $visit)
        <script>
            // Not while the driver is paying: a reload would close Razorpay's window.
            let busy = false;
            setInterval(() => busy || location.reload(), 60000);
        </script>
    @endif
    @if ($canPay)
        <script src="https://checkout.razorpay.com/v1/checkout.js" async></script>
        <script>
            (() => {
                const button = document.getElementById('pay');
                const message = document.getElementById('pay-message');
                const post = async (url, body = {}) => {
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                        body: JSON.stringify(body),
                    });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) throw new Error(data.message || 'Something went wrong. Please pay the attendant.');
                    return data;
                };
                const stop = (text) => {
                    busy = button.disabled = false;
                    message.textContent = text;
                };

                button.addEventListener('click', async () => {
                    busy = button.disabled = true;
                    message.textContent = '';
                    try {
                        if (!window.Razorpay) throw new Error('The payment window did not load. Check your connection and try again.');
                        const order = await post(@js(route('ticket.order', $query)));
                        let paid = false;
                        const checkout = new Razorpay({
                            ...order,
                            config: {
                                display: {
                                    blocks: { upi: { name: 'Pay by UPI', instruments: [{ method: 'upi' }] } },
                                    sequence: ['block.upi'],
                                    preferences: { show_default_blocks: false },
                                },
                            },
                            handler: async (result) => {
                                paid = true;
                                message.textContent = 'Checking your payment…';
                                try {
                                    await post(@js(route('ticket.verify', $query)), result);
                                    location.reload();
                                } catch {
                                    // The webhook may still bring it in, so don't invite a second payment.
                                    message.textContent = `We could not confirm the payment yet. Don't pay again: show the attendant payment ${result.razorpay_payment_id}.`;
                                }
                            },
                            modal: { ondismiss: () => paid || stop('Payment not finished. If money left your account, wait a minute before you try again.') },
                        });
                        checkout.on('payment.failed', ({ error }) => (message.textContent = error?.description || 'The payment failed. You can try again.'));
                        checkout.open();
                    } catch (error) {
                        stop(error.message);
                    }
                });
            })();
        </script>
    @endif
</body>
</html>
