<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\VisitStatus;
use App\Events\LotActivity;
use App\Models\OnlineOrder;
use App\Models\Payment;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Drivers paying from their ticket page. The amount is always worked out here, never taken from the browser. */
class OnlinePayments
{
    /** Razorpay's smallest payment. */
    private const MIN_PAISE = 100;

    /** An unpaid order of the same amount is used again for this long, so tapping twice doesn't make two. */
    private const REUSE_MINUTES = 30;

    public function __construct(private RazorpayGateway $gateway, private VisitService $visits) {}

    public function canPay(Visit $visit): bool
    {
        return $visit->status === VisitStatus::Inside
            && $this->gateway->enabledFor($visit->lot->organisation_id)
            && $this->paise($this->visits->costSoFar($visit)['due'] ?? 0) >= self::MIN_PAISE;
    }

    /** An order for what is due now. Call canPay() first. */
    public function order(Visit $visit): OnlineOrder
    {
        $due = $this->visits->costSoFar($visit)['due'];
        $open = OnlineOrder::where('visit_id', $visit->id)->whereNull('paid_at')->where('amount', $due)
            ->where('created_at', '>', now()->subMinutes(self::REUSE_MINUTES))->latest()->first();
        if ($open) {
            return $open;
        }

        $id = (string) Str::uuid();

        return OnlineOrder::create([
            'id' => $id,
            'visit_id' => $visit->id,
            'gateway_order_id' => $this->gateway->createOrder($this->paise($due), $id),
            'amount' => $due,
        ]);
    }

    public function paise(string|float|int $rupees): int
    {
        return (int) round((float) $rupees * 100);
    }

    /**
     * Save a payment Razorpay has confirmed. Called by the browser's check and by the
     * webhook, in any order and as often as they like; it is saved once. Money that
     * arrives after the vehicle left is saved too, as the business did receive it.
     */
    public function record(OnlineOrder $order, string $paymentId, ?string $bankRef = null, ?Carbon $paidAt = null): void
    {
        DB::transaction(function () use ($order, $paymentId, $bankRef, $paidAt) {
            // The same lock as an exit, so the gate sees the payment or the payment sees the exit.
            $visit = Visit::whereKey($order->visit_id)->lockForUpdate()->firstOrFail();
            if ($payment = Payment::firstWhere('gateway_ref', $paymentId)) {
                if ($bankRef && ! $payment->ref_no) {
                    $payment->update(['ref_no' => $bankRef]);
                }

                return;
            }

            $paidAt = ($paidAt ?? now())->copy()->utc();
            Payment::create([
                'visit_id' => $visit->id,
                'lot_id' => $visit->lot_id,
                'amount' => $order->amount,
                'method' => PaymentMethod::Online,
                'gateway_ref' => $paymentId,
                'ref_no' => $bankRef,
                'paid_at' => $paidAt,
            ]);
            $order->update(['paid_at' => $paidAt]);

            event(LotActivity::fromVisit($visit, 'paid', (float) $order->amount, PaymentMethod::Online->value));
        });
    }
}
