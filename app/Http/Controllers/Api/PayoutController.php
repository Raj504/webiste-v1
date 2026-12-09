<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Settlement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Payouts for the logged-in gym owner.
 *
 * Read-only on purpose. Actually paying a gym is real money leaving our
 * account, so marking a settlement as paid stays a human action done
 * outside this API. Nothing here writes to the database.
 *
 * Every query filters on the owner's own gym_id. One owner must never be
 * able to read another gym's money, so the gym id always comes from the
 * authenticated user and never from the request.
 */
class PayoutController extends Controller
{
    /**
     * How many payout rows we send per page of history.
     */
    private const PER_PAGE = 20;

    /**
     * GET /api/owner/gym/payouts/summary
     *
     * Lifetime earnings, money still owed, commission we deducted, and the
     * UPI id currently saved on the gym.
     */
    public function summary(Request $request): JsonResponse
    {
        $gym = $request->user()->gym;
        if (!$gym) {
            return ApiResponse::badRequest('gym_not_found', 'Gym not found.');
        }

        // All four queries below are SQL aggregates. We never pull settlement
        // rows into PHP to add them up — a busy gym could have thousands.

        // Money already transferred to this gym, all time.
        $lifetimeEarnings = Settlement::where('gym_id', $gym->id)
            ->where('payout_status', 'paid')
            ->sum('payout_amount');

        // Money earned but not transferred yet.
        $pendingAmount = Settlement::where('gym_id', $gym->id)
            ->where('payout_status', 'pending')
            ->sum('payout_amount');

        // How many bookings that pending amount covers.
        $pendingCount = Settlement::where('gym_id', $gym->id)
            ->where('payout_status', 'pending')
            ->count();

        // Our platform cut across every settlement, paid or pending.
        $totalCommission = Settlement::where('gym_id', $gym->id)
            ->sum('commission_amount');

        return ApiResponse::ok('payout_summary_fetched', 'Payout summary fetched.', [
            'summary' => [
                'lifetime_earnings' => (int) $lifetimeEarnings,
                'pending_amount'    => (int) $pendingAmount,
                'pending_count'     => (int) $pendingCount,
                'total_commission'  => (int) $totalCommission,
                // Read live off the gym record, not the snapshot stored on a
                // settlement — the owner may have changed their UPI since.
                'upi_id'            => $gym->upi_id,
            ],
        ]);
    }

    /**
     * GET /api/owner/gym/payouts
     *
     * Paginated payout history — one row per settlement, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        $gym = $request->user()->gym;
        if (!$gym) {
            return ApiResponse::badRequest('gym_not_found', 'Gym not found.');
        }

        $settlements = Settlement::where('gym_id', $gym->id)
            // Eager load so the booking reference costs one extra query for
            // the whole page instead of one query per row (no N+1).
            ->with('booking:id,booking_ref')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        $payouts = [];
        foreach ($settlements as $settlement) {
            $payouts[] = $this->format($settlement);
        }

        return ApiResponse::ok('payouts_fetched', 'Payouts fetched.', [
            'payouts'    => $payouts,
            'pagination' => [
                'current_page' => $settlements->currentPage(),
                'last_page'    => $settlements->lastPage(),
                'per_page'     => $settlements->perPage(),
                'total'        => $settlements->total(),
            ],
        ]);
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function format(Settlement $settlement): array
    {
        $booking = $settlement->booking;

        return [
            'id'                => $settlement->id,
            'date'              => $settlement->created_at->format('Y-m-d'),
            'booking_ref'       => $booking != null ? $booking->booking_ref : null,
            'gross_amount'      => $settlement->gross_amount,
            'commission_amount' => $settlement->commission_amount,
            'payout_amount'     => $settlement->payout_amount,
            'status'            => $settlement->payout_status,
            'paid_at'           => $settlement->paid_at != null
                ? $settlement->paid_at->format('Y-m-d')
                : null,
        ];
    }
}
