<?php

namespace App\Services\Admin;

use App\Models\AdminImpersonation;
use App\Models\Gym;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;

/**
 * "Log in as owner" - the three steps, in order.
 *
 *   1. start()     The admin panel. Writes the log row and makes a one-time code.
 *   2. exchange()  The website. Swaps the code for a normal owner token.
 *   3. end()       Exit button, or the time limit. Marks the row finished.
 *
 * The code is what travels in the link, so it is the only thing that has to
 * stay secret: it is random, good for 60 seconds, usable once, and only its
 * hash is stored.
 */
class ImpersonationService
{
    /**
     * Step 1. Records the visit and returns the plain one-time code.
     *
     * The caller has already checked that the gym has an owner.
     */
    public function start(Gym $gym, User $owner, string $adminName, string $reason, bool $readOnly, Request $request): string
    {
        $code = Str::random(48);

        AdminImpersonation::create([
            'admin_name'      => $adminName,
            'reason'          => $reason,
            'read_only'       => $readOnly,
            'gym_id'          => $gym->id,
            'owner_id'        => $owner->id,
            'gym_name'        => $gym->name,
            'owner_name'      => (string) $owner->name,
            'code_hash'       => hash('sha256', $code),
            'code_expires_at' => now()->addSeconds(AdminImpersonation::CODE_LIFETIME_SECONDS),
            'ip_address'      => $request->ip(),
            'user_agent'      => Str::limit((string) $request->userAgent(), 250, ''),
        ]);

        return $code;
    }

    /**
     * Step 2. Swaps a code for an owner token, once.
     *
     * Returns null when the code is wrong, too old or already used. The three
     * cases are not told apart, so the endpoint cannot be used to find out
     * which codes exist.
     *
     * The "use it once" part is the single UPDATE below: it only matches a row
     * that has not started yet, so if two requests arrive together, one of them
     * changes a row and the other changes none and is turned away.
     *
     * @return array{record: AdminImpersonation, owner: User, token: NewAccessToken}|null
     */
    public function exchange(string $code): ?array
    {
        $record = AdminImpersonation::where('code_hash', hash('sha256', $code))->first();

        if ($record === null) {
            return null;
        }

        $now = now();

        $claimed = AdminImpersonation::where('id', $record->id)
            ->whereNull('started_at')
            ->where('code_expires_at', '>', $now)
            ->update([
                'started_at' => $now,
                'expires_at' => $now->copy()->addMinutes(AdminImpersonation::SESSION_LIFETIME_MINUTES),
            ]);

        if ($claimed !== 1) {
            return null;
        }

        $owner = User::where('id', $record->owner_id)->where('role', 'owner')->first();

        // The owner was deleted in the seconds since the button was pressed.
        if ($owner === null) {
            AdminImpersonation::where('id', $record->id)
                ->update(['ended_at' => $now, 'ended_how' => 'expired']);

            return null;
        }

        // Same ability a normal owner login gets, so every owner route that
        // checks it treats this session the same way.
        $token = $owner->createToken(AdminImpersonation::TOKEN_NAME, ['role:owner']);

        $record->update(['token_id' => $token->accessToken->id]);

        return [
            'record' => $record->fresh(),
            'owner'  => $owner,
            'token'  => $token,
        ];
    }

    /**
     * Step 3. Marks a session finished. Safe to call twice: the first call
     * wins and later ones change nothing.
     *
     * $how is 'signed_out' (Exit button) or 'expired' (time limit).
     */
    public function end(int $tokenId, string $how): void
    {
        AdminImpersonation::where('token_id', $tokenId)
            ->whereNull('ended_at')
            ->update(['ended_at' => now(), 'ended_how' => $how]);
    }
}
