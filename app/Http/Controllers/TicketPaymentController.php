<?php

namespace App\Http\Controllers;

use App\Models\OnlineOrder;
use App\Models\Visit;
use App\Services\OnlinePayments;
use App\Services\RazorpayGateway;
use App\Services\TicketLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Throwable;

/** Paying from the ticket page with Razorpay Checkout. The signed ticket link stands in for a sign-in. */
class TicketPaymentController extends Controller
{
    public function __construct(private OnlinePayments $payments, private RazorpayGateway $gateway) {}

    /** Make a Razorpay order for the amount due now. */
    public function order(Request $request, string $visit, TicketLink $links): JsonResponse
    {
        $ticket = $this->ticket($request, $visit, $links);
        if (! $this->payments->canPay($ticket)) {
            return response()->json(['message' => 'Nothing can be paid online on this ticket now.'], 409);
        }

        try {
            $order = $this->payments->order($ticket);
        } catch (Throwable $e) {
            report($e);
            $refused = method_exists($e, 'getHttpStatusCode') && $e->getHttpStatusCode() === 401;

            return response()->json(['message' => 'Online payment is not working now. Please pay the attendant.'], $refused ? 401 : 500);
        }

        return response()->json([
            'key' => $this->gateway->keyId(),
            'order_id' => $order->gateway_order_id,
            'amount' => $this->payments->paise($order->amount),
            'currency' => 'INR',
            'name' => $ticket->lot->organisation->name,
            'description' => "Parking ticket {$ticket->token_no}",
        ]);
    }

    /** Check the signature Checkout gave the browser, then save the payment. */
    public function verify(Request $request, string $visit, TicketLink $links): JsonResponse
    {
        $ticket = $this->ticket($request, $visit, $links);
        $input = Validator::make($request->post(), [
            'razorpay_order_id' => ['required', 'string', 'max:64'],
            'razorpay_payment_id' => ['required', 'string', 'max:64'],
            'razorpay_signature' => ['required', 'string', 'max:128'],
        ]);
        if ($input->fails()) {
            return response()->json(['message' => $input->errors()->first()], 400);
        }

        $data = $input->validated();
        $order = OnlineOrder::where('visit_id', $ticket->id)->firstWhere('gateway_order_id', $data['razorpay_order_id']);
        if (! $order || ! $this->gateway->paymentIsGenuine($order->gateway_order_id, $data['razorpay_payment_id'], $data['razorpay_signature'])) {
            return response()->json(['message' => 'This payment could not be confirmed.'], 400);
        }
        $this->payments->record($order, $data['razorpay_payment_id']);

        return response()->json(['paid' => true]);
    }

    /**
     * Razorpay tells us about a paid order here, even if the driver closed the page.
     * Anything but a 2xx answer makes Razorpay send it again for a day.
     */
    public function webhook(Request $request): JsonResponse
    {
        if (! $this->gateway->webhookIsGenuine($request->getContent(), (string) $request->header('X-Razorpay-Signature'))) {
            return response()->json(['message' => 'Wrong signature.'], 400);
        }

        $payment = $request->json('payload.payment.entity');
        if ($request->json('event') === 'order.paid' && ($payment['status'] ?? null) === 'captured') {
            // Orders made outside this app are not ours to save.
            if ($order = OnlineOrder::firstWhere('gateway_order_id', $payment['order_id'] ?? '')) {
                $this->payments->record($order, $payment['id'], $payment['acquirer_data']['rrn'] ?? null, Carbon::createFromTimestamp($payment['created_at']));
            }
        }

        return response()->json(['ok' => true]);
    }

    private function ticket(Request $request, string $visit, TicketLink $links): Visit
    {
        $ticket = Visit::with(['lot:id,name,ticket_key,organisation_id', 'lot.organisation:id,name'])->find($visit);
        abort_unless($ticket && $links->valid($ticket, (string) $request->query('s')), 404, 'Ticket not found.');

        return $ticket;
    }
}
