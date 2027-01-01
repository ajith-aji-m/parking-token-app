<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Events\LotActivity;
use App\Models\OnlineOrder;
use App\Models\Payment;
use App\Models\Visit;
use App\Services\RazorpayGateway;
use App\Services\ShiftService;
use App\Services\TicketLink;
use App\Services\VisitService;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Razorpay\Api\Errors\BadRequestError;
use RuntimeException;
use Tests\Feature\Api\GateTestCase;

class TicketPaymentTest extends GateTestCase
{
    private Visit $visit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['auth']->forgetGuards();
        $this->travelTo('2027-01-10 06:00:00');
        config(['services.razorpay' => ['key_id' => 'rzp_test_x', 'key_secret' => 'secret', 'webhook_secret' => 'hook', 'organisation_id' => $this->lot->organisation_id]]);
        $this->visit = $this->enter('TN01AB1234');
    }

    private function enter(string $plate): Visit
    {
        return app(VisitService::class)->recordEntry($this->lot, $this->ravi, ['plate' => $plate, 'vehicle_type_id' => $this->car->id, 'entry_at' => now()->subHours(3)]);
    }

    /** Razorpay's order API is replaced; signatures are checked for real. */
    private function gateway(callable $expect): void
    {
        $this->partialMock(RazorpayGateway::class, fn (MockInterface $m) => $expect($m->shouldReceive('createOrder')));
    }

    private function send(string $action, array $data = [], ?Visit $visit = null): TestResponse
    {
        return $this->postJson(str_replace('?', "/{$action}?", app(TicketLink::class)->for($visit ?? $this->visit)), $data);
    }

    private function order(float $amount = 40, string $id = 'order_1', ?Visit $visit = null): OnlineOrder
    {
        return OnlineOrder::create(['visit_id' => ($visit ?? $this->visit)->id, 'gateway_order_id' => $id, 'amount' => $amount]);
    }

    private function success(string $order = 'order_1', string $payment = 'pay_1'): array
    {
        return ['razorpay_order_id' => $order, 'razorpay_payment_id' => $payment, 'razorpay_signature' => hash_hmac('sha256', "{$order}|{$payment}", 'secret')];
    }

    private function webhook(array $payment = [], string $event = 'order.paid', string $secret = 'hook'): TestResponse
    {
        $body = json_encode(['event' => $event, 'payload' => ['payment' => ['entity' => [
            'id' => 'pay_1', 'order_id' => 'order_1', 'status' => 'captured', 'amount' => 4000, 'created_at' => now()->timestamp, 'acquirer_data' => ['rrn' => '700112233'], ...$payment,
        ]]]]);

        return $this->call('POST', '/webhooks/payments', server: ['HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, $secret), 'CONTENT_TYPE' => 'application/json'], content: $body);
    }

    public function test_the_order_is_for_the_amount_due_whatever_the_browser_sends(): void
    {
        $this->gateway(fn ($m) => $m->once()->withArgs(fn (int $paise, string $receipt) => $paise === 4000 && strlen($receipt) <= 40)->andReturn('order_9'));

        $this->send('order', ['amount' => 100])->assertOk()
            ->assertJson(['key' => 'rzp_test_x', 'order_id' => 'order_9', 'amount' => 4000, 'currency' => 'INR'])
            ->assertDontSee('secret');
        $this->send('order')->assertOk()->assertJson(['order_id' => 'order_9']); // a second tap uses the same order
        $this->assertSame('40.00', OnlineOrder::sole()->amount);
    }

    public function test_the_button_shows_only_when_something_can_be_paid(): void
    {
        $url = app(TicketLink::class)->for($this->visit);
        $this->get($url)->assertSee('Pay ₹40 by UPI');

        config(['services.razorpay.organisation_id' => $this->lot->organisation_id + 1]); // another business owns the keys
        $this->get($url)->assertDontSee('by UPI')->assertDontSee('checkout.razorpay.com');
        $this->send('order')->assertStatus(409);

        config(['services.razorpay.organisation_id' => $this->lot->organisation_id]);
        app(VisitService::class)->recordExit($this->visit, $this->ravi, PaymentMethod::Cash);
        $this->get($url)->assertDontSee('by UPI');
        $this->send('order')->assertStatus(409);
    }

    public function test_razorpay_errors_are_shown_without_details(): void
    {
        $this->gateway(fn ($m) => $m->twice()->andThrowExceptions([new RuntimeException('internal'), new BadRequestError('Authentication failed', 'BAD_REQUEST_ERROR', 401)]));

        $this->send('order')->assertStatus(500)->assertDontSee('internal');
        $this->send('order')->assertStatus(401)->assertDontSee('Authentication');
        $this->assertSame(0, OnlineOrder::count());
    }

    public function test_a_verified_payment_is_saved_once(): void
    {
        $this->order();
        $this->send('verify', $this->success())->assertOk()->assertJson(['paid' => true]);
        $this->send('verify', $this->success())->assertOk();
        $this->webhook()->assertOk();

        $payment = Payment::sole();
        $this->assertSame(['40.00', PaymentMethod::Online, 'pay_1', '700112233', null], [$payment->amount, $payment->method, $payment->gateway_ref, $payment->ref_no, $payment->shift_id]);
        $this->assertNotNull(OnlineOrder::sole()->paid_at);
        Event::assertDispatchedTimes(LotActivity::class, 2); // the entry and one payment
        $this->get(app(TicketLink::class)->for($this->visit))->assertSee('Paid')->assertSee('₹40')->assertDontSee('by UPI');
    }

    public function test_wrong_or_missing_details_save_nothing(): void
    {
        $this->order();
        $this->send('verify', [...$this->success(), 'razorpay_signature' => str_repeat('0', 64)])->assertStatus(400);
        $this->send('verify', ['razorpay_order_id' => 'order_1'])->assertStatus(400);
        $this->send('verify', $this->success('order_unknown'))->assertStatus(400);

        // A genuine payment for another ticket.
        $this->order(10, 'order_2', $this->enter('TN02'));
        $this->send('verify', $this->success('order_2'))->assertStatus(400);

        $this->postJson("/t/{$this->visit->id}/verify?s=0123456789abcdef", $this->success())->assertNotFound();
        $this->postJson("/t/{$this->visit->id}/order?s=0123456789abcdef")->assertNotFound();
        $this->assertSame(0, Payment::count());
    }

    public function test_the_webhook_alone_marks_the_ticket_paid(): void
    {
        $this->order();
        $this->webhook(secret: 'guess')->assertStatus(400);
        $this->webhook(event: 'payment.failed')->assertOk();
        $this->webhook(['status' => 'authorized'])->assertOk();
        $this->webhook(['order_id' => 'order_elsewhere'])->assertOk();
        $this->assertSame(0, Payment::count());

        $this->webhook()->assertOk();
        $this->webhook()->assertOk();
        $this->assertSame('40.00', Payment::sole()->amount);

        config(['services.razorpay.webhook_secret' => null]);
        $this->webhook(secret: '')->assertStatus(400);
    }

    public function test_the_gate_takes_only_what_is_left(): void
    {
        $shift = app(ShiftService::class)->start($this->ravi);
        $this->order();
        $this->webhook();

        $this->travel(61)->minutes(); // past 4 h: ₹60 in all
        $this->assertEquals(['fee' => 60.0, 'paid' => 40.0, 'due' => 20.0], collect(app(VisitService::class)->costSoFar($this->visit))->only(['fee', 'paid', 'due'])->all());
        $visit = app(VisitService::class)->recordExit($this->visit, $this->ravi, PaymentMethod::Cash);

        $this->assertSame('60.00', $visit->fee);
        $this->assertSame('20.00', $visit->payments()->where('method', 'cash')->sole()->amount);
        $this->assertSame('20.00', app(ShiftService::class)->end($shift, $this->ravi)->cash_expected);
    }

    public function test_a_paid_vehicle_leaves_without_another_payment(): void
    {
        $this->order();
        $this->webhook();
        app(VisitService::class)->recordExit($this->visit, $this->ravi, PaymentMethod::Cash);
        $this->assertSame(1, Payment::count());
    }

    public function test_money_that_arrives_after_the_exit_is_kept_on_record(): void
    {
        $this->order();
        app(VisitService::class)->recordExit($this->visit, $this->ravi, PaymentMethod::Cash);
        $this->send('verify', $this->success())->assertOk();

        $this->assertSame(80.0, app(VisitService::class)->paid($this->visit));
    }
}
