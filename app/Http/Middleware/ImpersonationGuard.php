<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use App\Models\AdminImpersonation;
use App\Services\Admin\ImpersonationService;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a borrowed owner session on a short leash.
 *
 * Sits behind auth:sanctum. A normal token passes straight through. A token
 * that came from "Log in as owner" has to pass three more checks, on every
 * request:
 *
 *   1. It still has a live row in admin_impersonations, inside its time limit.
 *      Sanctum 2 has no token expiry of its own, so the limit is enforced here.
 *   2. If the visit was opened view only (the default), it only reads.
 *      Anything other than GET or HEAD is refused, so a support visit cannot
 *      change a plan, a price or a member by accident. A visit opened with
 *      "Allow changes" skips this check.
 *   3. Logging out is always allowed, which the Exit button needs.
 */
class ImpersonationGuard
{
    public function __construct(private ImpersonationService $impersonations)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user  = $request->user();
        $token = $user ? $user->currentAccessToken() : null;

        // Not a borrowed session - nothing to check.
        if (!($token instanceof PersonalAccessToken) || $token->name !== AdminImpersonation::TOKEN_NAME) {
            return $next($request);
        }

        $record = AdminImpersonation::where('token_id', $token->id)->first();

        if ($record === null || !$record->isActive()) {
            // Past its time, or already ended: take the token away so it cannot
            // be tried again, and record how it ended.
            $this->impersonations->end($token->id, 'expired');
            $token->delete();

            return ApiResponse::unauthorized(
                'impersonation_ended',
                'This admin session has ended. Open the owner account again from the admin panel.',
            );
        }

        $isRead = in_array($request->method(), ['GET', 'HEAD'], true);

        if ($record->read_only && !$isRead && !$request->is('api/auth/logout')) {
            return response()->json([
                'success' => false,
                'code'    => 'impersonation_read_only',
                'message' => 'You are viewing this account as an admin. Changes are turned off.',
                'errors'  => null,
            ], 403);
        }

        return $next($request);
    }
}
