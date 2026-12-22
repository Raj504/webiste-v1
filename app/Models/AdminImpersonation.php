<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One time somebody on the team opened a gym owner's account from the admin
 * panel. See the migration for what each column is for.
 *
 * Rows are only ever added and then filled in. Nothing deletes them.
 */
class AdminImpersonation extends Model
{
    /** The name given to the Sanctum token that an impersonation hands out. */
    public const TOKEN_NAME = 'impersonation';

    /** How long the one-time code in the link works, in seconds. */
    public const CODE_LIFETIME_SECONDS = 60;

    /** How long the borrowed session works once it has started, in minutes. */
    public const SESSION_LIFETIME_MINUTES = 60;

    protected $fillable = [
        'admin_name',
        'reason',
        'read_only',
        'gym_id',
        'owner_id',
        'gym_name',
        'owner_name',
        'code_hash',
        'code_expires_at',
        'started_at',
        'expires_at',
        'token_id',
        'ended_at',
        'ended_how',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'read_only'       => 'boolean',
        'code_expires_at' => 'datetime',
        'started_at'      => 'datetime',
        'expires_at'      => 'datetime',
        'ended_at'        => 'datetime',
    ];

    /**
     * True while the borrowed session can still be used: it has started, has
     * not been ended and is inside its time limit.
     */
    public function isActive(): bool
    {
        return $this->started_at !== null
            && $this->ended_at === null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }

    /**
     * One word for the access log page.
     *
     *   waiting   - the link was made but not opened yet
     *   unused    - the link was never opened and is now too old to open
     *   active    - the account is open right now
     *   signed_out - they pressed Exit
     *   expired   - the time limit ran out
     */
    public function statusLabel(): string
    {
        if ($this->started_at === null) {
            return $this->code_expires_at->isFuture() ? 'waiting' : 'unused';
        }

        if ($this->ended_at !== null) {
            return $this->ended_how === 'signed_out' ? 'signed_out' : 'expired';
        }

        return $this->expires_at->isFuture() ? 'active' : 'expired';
    }
}
