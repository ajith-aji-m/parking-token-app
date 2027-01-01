<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/** Signing admins in to the app's owner screens with the email and password they use on the web. */
class OwnerAccess
{
    private const TRIES_PER_MINUTE = 5;

    /** @return array{token: string, owner: User} */
    public function signIn(string $email, string $password, string $deviceId, ?string $ip): array
    {
        $key = 'owner-login:'.Str::transliterate(Str::lower($email)).'|'.$ip;
        if (RateLimiter::hit($key) > self::TRIES_PER_MINUTE) {
            throw new TooManyRequestsHttpException(RateLimiter::availableIn($key), 'Too many tries. Wait a minute and try again.');
        }

        $owner = User::where('email', $email)->where('role', Role::Admin->value)->where('active', true)->whereNotNull('organisation_id')->first();

        // Check a password even for an unknown email, so the time taken doesn't tell who has an account.
        static $unused;
        $matches = Hash::check($password, $owner?->password ?? ($unused ??= Hash::make(Str::random())));
        if (! $owner || ! $matches) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        RateLimiter::clear($key);

        // Signing in again on the same phone replaces its earlier sign-in.
        $owner->tokens()->where('name', $deviceId)->delete();

        return ['token' => $owner->createToken($deviceId, ['owner'])->plainTextToken, 'owner' => $owner];
    }
}
