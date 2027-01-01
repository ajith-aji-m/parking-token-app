<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Visit;
use App\Services\TicketLink;
use App\Services\VisitService;
use Illuminate\Support\Str;
use Tests\Feature\Api\GateTestCase;

class TicketPageTest extends GateTestCase
{
    private Visit $visit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['auth']->forgetGuards(); // the driver isn't signed in
        $this->travelTo('2027-01-10 06:00:00');
        $this->visit = app(VisitService::class)->recordEntry($this->lot, $this->ravi, ['plate' => 'TN01AB1234', 'vehicle_type_id' => $this->car->id, 'token_no' => 'A1-0001', 'entry_at' => now()->subHours(3)]);
    }

    private function url(): string
    {
        return app(TicketLink::class)->for($this->visit->fresh());
    }

    public function test_a_driver_sees_the_time_and_the_amount_due_now(): void
    {
        $this->get($this->url())->assertOk()
            ->assertSee(['Central Station Lot', 'Amount due now', '₹40', 'Parked for 3 h', 'First 2 h', 'TN01AB1234', 'A1-0001', '10 Jan, 8:30 am'])
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertHeader('Referrer-Policy', 'strict-origin');

        $this->travel(61)->minutes();
        $this->get($this->url())->assertSee('₹60')->assertSee('Parked for 4 h 1 min');
    }

    public function test_it_shows_what_was_paid_or_that_the_ticket_is_closed(): void
    {
        app(VisitService::class)->recordExit($this->visit, $this->ravi, PaymentMethod::Cash);
        $this->get($this->url())->assertOk()->assertSee('Left, and paid')->assertSee('₹40')->assertDontSee('Amount due now');

        $this->visit = app(VisitService::class)->recordEntry($this->lot, $this->ravi, ['plate' => 'TN02', 'vehicle_type_id' => $this->car->id]);
        app(VisitService::class)->cancel($this->visit, $this->admin, 'typed twice');
        $this->get($this->url())->assertOk()->assertSee('This ticket is closed')->assertDontSee('typed twice');
    }

    public function test_wrong_links_and_tickets_that_have_not_synced_look_the_same(): void
    {
        $wrong = $this->get("/t/{$this->visit->id}?s=0123456789abcdef")->assertNotFound()->assertDontSee('TN01AB1234')->getContent();
        $this->assertSame($wrong, $this->get("/t/{$this->visit->id}")->assertNotFound()->getContent());
        $this->assertSame($wrong, $this->get('/t/'.Str::uuid().'?s=0123456789abcdef')->assertNotFound()->getContent());
        $this->get('/t/12')->assertNotFound();
    }

    public function test_a_phone_can_sign_the_link_itself(): void
    {
        $this->actingAs($this->ravi->withAccessToken($this->ravi->createToken('p', ['gate'])->accessToken), 'sanctum');
        $branch = $this->getJson('/api/config')->assertOk()->json('branch');
        $this->assertSame(url('/t'), $branch['ticket_url']);

        $link = "{$branch['ticket_url']}/{$this->visit->id}?s=".substr(hash_hmac('sha256', $this->visit->id, $branch['ticket_key']), 0, 16);
        $this->assertSame($this->url(), $link);
        $this->get($link)->assertOk();

        // The example in docs/API.md.
        $this->assertSame('346d03e4dbfb6575', app(TicketLink::class)->signature('00112233445566778899aabbccddeeff', '0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a01'));
    }
}
