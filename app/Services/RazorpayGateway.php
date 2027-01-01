<?php

namespace App\Services;

use Razorpay\Api\Api;
use Razorpay\Api\Errors\SignatureVerificationError;

/** The only class that talks to Razorpay. Its keys come from RAZORPAY_* in .env. */
class RazorpayGateway
{
    public function keyId(): ?string
    {
        return config('services.razorpay.key_id');
    }

    /** The keys belong to one business, so only its tickets can be paid online. */
    public function enabledFor(int $organisationId): bool
    {
        return $this->keyId() && config('services.razorpay.key_secret')
            && (int) config('services.razorpay.organisation_id') === $organisationId;
    }

    /** @return string the Razorpay order id */
    public function createOrder(int $paise, string $receipt): string
    {
        return $this->api()->order->create(['amount' => $paise, 'currency' => 'INR', 'receipt' => $receipt])->id;
    }

    public function paymentIsGenuine(string $orderId, string $paymentId, string $signature): bool
    {
        return $this->verify("{$orderId}|{$paymentId}", $signature, config('services.razorpay.key_secret'));
    }

    public function webhookIsGenuine(string $body, string $signature): bool
    {
        return $this->verify($body, $signature, config('services.razorpay.webhook_secret'));
    }

    private function verify(string $payload, string $signature, ?string $secret): bool
    {
        try {
            $this->api()->utility->verifySignature($payload, $signature, $secret);

            return true;
        } catch (SignatureVerificationError) {
            return false;
        }
    }

    private function api(): Api
    {
        return new Api($this->keyId(), config('services.razorpay.key_secret'));
    }
}
