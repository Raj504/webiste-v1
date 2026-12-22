<?php

namespace App\Http\Controllers\Api\Admin;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Gym;
use App\Services\Admin\ImpersonationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The website's half of "Log in as owner".
 *
 * The admin panel sends the browser to /impersonate?code=... on the website,
 * and that page calls this endpoint with the code. It is public on purpose -
 * the website has no token yet, that is what it is here to get - so the code
 * is the only thing protecting it. See ImpersonationService::exchange.
 */
class ImpersonationController extends Controller
{
    public function __construct(private ImpersonationService $impersonations)
    {
    }

    /**
     * POST /api/admin/impersonation/exchange
     * Body: { "code": "..." }
     *
     * The response has the same shape as an owner login, plus an
     * "impersonation" block that drives the "viewing as" banner.
     */
    public function exchange(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:100'],
        ]);

        $result = $this->impersonations->exchange($request->input('code'));

        if ($result === null) {
            return ApiResponse::unauthorized(
                'impersonation_code_invalid',
                'This link has expired or was already used. Press Log in as owner in the admin panel again.',
            );
        }

        $record = $result['record'];
        $owner  = $result['owner'];
        $gym    = Gym::find($record->gym_id);

        $data = [
            'access_token' => $result['token']->plainTextToken,
            'token_type'   => 'Bearer',
            'user' => [
                'id'    => $owner->id,
                'name'  => $owner->name,
                'email' => $owner->email,
                'phone' => $owner->phone,
                'role'  => $owner->role,
            ],
            'impersonation' => [
                'gym_id'     => $record->gym_id,
                'gym_name'   => $record->gym_name,
                'owner_name' => $record->owner_name,
                'read_only'  => (bool) $record->read_only,
                'expires_at' => $record->expires_at->toIso8601String(),
                'exit_url'   => route('admin.gyms.show', $record->gym_id),
            ],
        ];

        if ($gym) {
            $data['gym'] = [
                'id'           => $gym->id,
                'name'         => $gym->name,
                'city'         => $gym->city,
                'status'       => $gym->status,
                'monthly_rate' => $gym->monthly_rate,
                'pricing'      => $gym->pricing,
            ];
        }

        return ApiResponse::ok(
            'impersonation_started',
            'Viewing the owner account.',
            $data,
        );
    }
}
