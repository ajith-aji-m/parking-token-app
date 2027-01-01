<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/** Signing attendants in and out of the gate app with their phone number and PIN. */
class AttendantAccess
{
    /** Wrong PINs allowed for one number from one network, per 15 minutes. */
    private const TRIES_PER_NETWORK = 5;

    /** Wrong PINs allowed for one number from anywhere, per day. A 4-digit PIN is guessable without this. */
    private const TRIES_PER_DAY = 30;

    /** @return array{token: string, attendant: User} */
    public function signIn(string $phone, string $pin, string $deviceId, ?string $ip): array
    {
        $this->countTry($phone, $ip);

        $attendant = User::attendants()->where('phone', $phone)->first();

        // Check a PIN even for an unknown number, so the time taken doesn't tell who works here.
        $matches = Hash::check($pin, $attendant?->pin_hash ?? $this->unusedHash());
        if (! $attendant || ! $matches) {
            throw ValidationException::withMessages(['phone' => 'The phone number or PIN is wrong.']);
        }

        RateLimiter::clear($this->networkKey($phone, $ip));
        $this->forgetTries($phone);

        $token = DB::transaction(function () use ($attendant, $deviceId) {
            $attendant->setRawAttributes(User::whereKey($attendant->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            if (! $attendant->active || ! $attendant->lot_id) {
                throw new AccessDeniedHttpException('Your sign-in is switched off. Ask your admin.');
            }

            // Signing in again on the same phone replaces its earlier sign-in.
            $this->closeDevice($attendant, $deviceId);
            $attendant->attendantSessions()->create(['lot_id' => $attendant->lot_id, 'device_id' => $deviceId, 'login_at' => now()]);

            return $attendant->createToken($deviceId, ['gate'])->plainTextToken;
        });

        return ['token' => $token, 'attendant' => $attendant];
    }

    public function signOut(User $attendant, string $deviceId): void
    {
        DB::transaction(fn () => $this->closeDevice($attendant, $deviceId));
    }

    /** Used when an attendant is switched off, moved to another branch or given a new PIN. */
    public function signOutEverywhere(User $attendant): void
    {
        DB::transaction(function () use ($attendant) {
            $attendant->tokens()->delete();
            $attendant->attendantSessions()->whereNull('logout_at')->update(['logout_at' => now()]);
        });
    }

    /**
     * Whether the attendant worked at a branch at a given time: it is their branch now, or
     * the one they had last signed in to by then. After a move, this lets their phone
     * still send what it recorded at the old branch.
     */
    public function workedAt(User $attendant, int $lotId, Carbon $at): bool
    {
        return $attendant->lot_id === $lotId
            || $attendant->attendantSessions()->where('login_at', '<=', $at)->latest('login_at')->latest('id')->value('lot_id') === $lotId;
    }

    /** Lets an attendant who was locked out try again, for example after a PIN reset. */
    public function forgetTries(string $phone): void
    {
        RateLimiter::clear($this->dayKey($phone));
    }

    private function closeDevice(User $attendant, string $deviceId): void
    {
        $attendant->tokens()->where('name', $deviceId)->delete();
        $attendant->attendantSessions()->where('device_id', $deviceId)->whereNull('logout_at')->update(['logout_at' => now()]);
    }

    /** Counts the try before checking the PIN, so parallel requests can't slip past the limit. */
    private function countTry(string $phone, ?string $ip): void
    {
        $limits = [
            [$this->networkKey($phone, $ip), self::TRIES_PER_NETWORK, 15 * 60],
            [$this->dayKey($phone), self::TRIES_PER_DAY, 24 * 60 * 60],
        ];

        foreach ($limits as [$key, $max, $seconds]) {
            if (RateLimiter::hit($key, $seconds) > $max) {
                throw new TooManyRequestsHttpException(RateLimiter::availableIn($key), 'Too many wrong tries. Wait and try again, or ask your admin to reset your PIN.');
            }
        }
    }

    private function networkKey(string $phone, ?string $ip): string
    {
        return "gate-login:{$phone}|{$ip}";
    }

    private function dayKey(string $phone): string
    {
        return "gate-login-day:{$phone}";
    }

    private function unusedHash(): string
    {
        static $hash;

        return $hash ??= Hash::make('no one has this PIN');
    }
}
