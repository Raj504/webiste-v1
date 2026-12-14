<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Issues a short-lived token that proves "this phone/email + role passed OTP".
 *
 * Why:
 *   After OTP verification, the client needs to send more data (name, gym info)
 *   before a user record is created. We can't issue a Sanctum token yet because
 *   there is no user. We can't trust the phone/email again because the OTP is
 *   burned. So we issue a temp token, store it in cache, and consume it in
 *   /register.
 *
 * The stored payload carries either a 'phone' key (travelers) or an 'email'
 * key (gym owners), never both. Whoever consumes it reads the one it needs.
 *
 * Lifetime: 15 minutes — enough for the user to fill the remaining form steps.
 */
class TempTokenService
{
    private const TTL_MINUTES = 15;
    private const CACHE_PREFIX = 'gympass_temp_token:';

    /**
     * Issue a new temp token for a verified phone + role pair (travelers).
     */
    public function issue(string $phone, string $role): string
    {
        return $this->store(['phone' => $phone, 'role' => $role]);
    }

    /**
     * Issue a new temp token for a verified email + role pair (gym owners).
     */
    public function issueForEmail(string $email, string $role): string
    {
        return $this->store(['email' => $email, 'role' => $role]);
    }

    /**
     * Consume a temp token.
     *
     * Returns the stored payload on success, null otherwise. Consuming removes
     * the token — it cannot be reused.
     */
    public function consume(string $token): ?array
    {
        $key = self::CACHE_PREFIX . $token;

        $payload = Cache::get($key);

        if (!$payload) {
            return null;
        }

        Cache::forget($key);

        return $payload;
    }

    /**
     * Put a payload in the cache under a fresh random token.
     */
    private function store(array $payload): string
    {
        $token = Str::random(64);

        Cache::put(
            self::CACHE_PREFIX . $token,
            $payload,
            now()->addMinutes(self::TTL_MINUTES)
        );

        return $token;
    }
}
