<?php

namespace App\Services\Auth;

use App\Exceptions\OtpDeliveryException;
use App\Mail\OtpMail;
use App\Models\OtpCode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sends and checks one-time codes.
 *
 * There are two channels:
 *   - phone  → travelers. The SMS provider is not bought yet, so the code is
 *              only written to the log (see dispatchSms).
 *   - email  → gym owners. Real email, over the same SMTP as invoices.
 *
 * Both channels share the same expiry, attempt limit and rate limit. The
 * phone/email specific parts are only the column name and how the code is
 * delivered, so the shared work lives in the private helpers at the bottom.
 */
class OtpService
{
    /**
     * OTP expiry window in seconds.
     */
    private const EXPIRY_SECONDS = 300; // 5 minutes

    /**
     * Max failed attempts before an OTP is permanently invalidated.
     */
    private const MAX_ATTEMPTS = 5;

    /**
     * How many OTP requests per phone/email per hour before rate-limiting.
     */
    private const MAX_SENDS_PER_HOUR = 5;

    // ─────────────────────────────────────────
    // Phone channel — travelers
    // ─────────────────────────────────────────

    /**
     * Generate a new OTP for a phone number and dispatch it by SMS.
     *
     * Throws \RuntimeException on rate-limit.
     */
    public function send(string $phone, string $role): OtpCode
    {
        $otpCode = $this->createCode('phone', $phone, $role);

        $this->dispatchSms($phone, $otpCode->code);

        return $otpCode;
    }

    /**
     * Verify an OTP submitted against a phone number.
     *
     * Returns the matching OtpCode on success, null on any failure.
     */
    public function verify(string $phone, string $code, string $role): ?OtpCode
    {
        return $this->checkCode('phone', $phone, $code, $role);
    }

    // ─────────────────────────────────────────
    // Email channel — gym owners
    // ─────────────────────────────────────────

    /**
     * Generate a new OTP for an email address and dispatch it by email.
     *
     * Throws \RuntimeException on rate-limit.
     */
    public function sendToEmail(string $email, string $role): OtpCode
    {
        $otpCode = $this->createCode('email', $email, $role);

        $this->dispatchEmail($email, $otpCode->code);

        return $otpCode;
    }

    /**
     * Verify an OTP submitted against an email address.
     *
     * Returns the matching OtpCode on success, null on any failure.
     */
    public function verifyEmail(string $email, string $code, string $role): ?OtpCode
    {
        return $this->checkCode('email', $email, $code, $role);
    }

    // ─────────────────────────────────────────
    // Shared work
    // ─────────────────────────────────────────

    /**
     * Rate-limit, burn any older unused codes, then store a fresh one.
     *
     * @param string $column 'phone' or 'email'
     * @param string $value  the actual phone number or email address
     */
    private function createCode(string $column, string $value, string $role): OtpCode
    {
        $this->enforceRateLimit($column, $value);

        // Invalidate any previous unused OTPs for this recipient + role
        OtpCode::where($column, $value)
            ->where('role', $role)
            ->where('is_used', false)
            ->update(['is_used' => true]);

        return OtpCode::create([
            $column      => $value,
            'code'       => $this->generateCode(),
            'role'       => $role,
            'expires_at' => Carbon::now()->addSeconds(self::EXPIRY_SECONDS),
        ]);
    }

    /**
     * Find the newest live code for this recipient and compare it.
     *
     * @param string $column 'phone' or 'email'
     */
    private function checkCode(string $column, string $value, string $code, string $role): ?OtpCode
    {
        /** @var OtpCode|null $record */
        $record = OtpCode::where($column, $value)
            ->where('role', $role)
            ->where('is_used', false)
            ->where('expires_at', '>', Carbon::now())
            ->latest()
            ->first();

        if (!$record) {
            return null;
        }

        // Increment attempt counter on every check
        $record->increment('attempts');

        if ($record->attempts > self::MAX_ATTEMPTS) {
            // Too many wrong guesses — burn this OTP
            $record->update(['is_used' => true]);
            return null;
        }

        if (!$this->codesMatch($record->code, $code)) {
            return null;
        }

        // Mark as used so it cannot be replayed
        $record->update(['is_used' => true]);

        return $record;
    }

    /**
     * Generate the OTP code string.
     */
    private function generateCode(): string
    {
        // 4-digit numeric OTP to match the frontend UI
        return str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Compare OTP codes.
     *
     * DEV BYPASS:
     *   If the submitted code is '0000', it always passes in non-production.
     *   This lets frontend/QA test the full flow without a live SMS provider.
     *
     * when MSG91 is available:
     *   Remove the bypass block below. The hash_equals check is all you need.
     */
    private function codesMatch(string $stored, string $submitted): bool
    {
        // DEV BYPASS — remove this block when MSG91 is live
        if (!app()->isProduction() && $submitted === '0000') {
            Log::channel('single')->info('[OTP] Dev bypass used — bypassing OTP verification');
            return true;
        }
        // END DEV BYPASS

        // Constant-time comparison to prevent timing attacks
        return hash_equals($stored, $submitted);
    }

    /**
     * Dispatch the OTP via SMS.
     *
     * when MSG91 is available:
     *   Replace the Log::info() line with the MSG91 API call.
     *   Suggested: create App\Services\Sms\Msg91Service and inject it here.
     *
     *   Example MSG91 call:
     *     $this->msg91->sendOtp($phone, $code);
     */
    private function dispatchSms(string $phone, string $code): void
    {
        // when MSG91 is available: replace with real SMS dispatch
        Log::channel('single')->info("[OTP] Dev mode — OTP for {$phone}: {$code}");
    }

    /**
     * Dispatch the OTP via email.
     *
     * Sent immediately rather than queued, so the owner is not waiting on a
     * queue worker while the OTP screen is open.
     */
    private function dispatchEmail(string $email, string $code): void
    {
        try {
            Mail::to($email)->send(new OtpMail($code, (int) (self::EXPIRY_SECONDS / 60)));
        } catch (\Throwable $e) {
            // Log the real transport error, then hand the caller something it
            // can turn into a JSON response. An uncaught transport failure
            // bubbles out as a 500 and the browser blames CORS for it.
            Log::error('[OTP] Email dispatch failed for ' . $email . ': ' . $e->getMessage());

            throw new OtpDeliveryException(
                'Could not send the code to your email right now. Please try again.',
                0,
                $e
            );
        }
    }

    /**
     * Throw if this recipient has exceeded the send limit in the last hour.
     *
     * This matters most on the email channel: /owner/send-otp needs no login,
     * so without this anyone could point it at a stranger's inbox on repeat.
     *
     * @param string $column 'phone' or 'email'
     */
    private function enforceRateLimit(string $column, string $value): void
    {
        $recent = OtpCode::where($column, $value)
            ->where('created_at', '>', Carbon::now()->subHour())
            ->count();

        if ($recent >= self::MAX_SENDS_PER_HOUR) {
            throw new \RuntimeException(
                "Too many OTP requests. Please wait before requesting another code."
            );
        }
    }
}
