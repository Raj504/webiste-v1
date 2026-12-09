<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Gym reviews.
 *
 * Two audiences in one controller:
 *  - the gym owner reads the list + summary and posts replies
 *  - the traveller posts a review after a paid booking
 */
class ReviewController extends Controller
{
    /** How many reviews one dashboard page shows. */
    private const PER_PAGE = 15;

    /**
     * GET /api/owner/gym/reviews
     * The owner dashboard list — newest first, paginated.
     */
    public function index(Request $request): JsonResponse
    {
        $gym = $request->user()->gym;
        if (!$gym) {
            return ApiResponse::badRequest('gym_not_found', 'Gym not found.');
        }

        // with() loads every reviewer and booking in two extra queries instead
        // of one query per row (no N+1). orderByDesc on created_at matches the
        // (gym_id, created_at) index on the table. The second sort on id is a
        // tiebreaker: without it two reviews saved in the same second can swap
        // places between pages, so "load more" could repeat or skip one.
        $page = $gym->reviews()
            ->with(['user', 'booking'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        $reviews = [];
        foreach ($page->items() as $review) {
            $reviews[] = $this->format($review, $request);
        }

        return ApiResponse::ok('reviews_fetched', 'Reviews fetched.', [
            'reviews'    => $reviews,
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'per_page'     => $page->perPage(),
                'total'        => $page->total(),
            ],
        ]);
    }

    /**
     * GET /api/owner/gym/reviews/summary
     * Header numbers for the dashboard: average, total, and how many reviews
     * sit at each star level.
     *
     * One grouped query gives us the per-star counts; the average and the
     * total are worked out from those counts in PHP, so we never hit the
     * database five more times.
     */
    public function summary(Request $request): JsonResponse
    {
        $gym = $request->user()->gym;
        if (!$gym) {
            return ApiResponse::badRequest('gym_not_found', 'Gym not found.');
        }

        $countsByRating = $gym->reviews()
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        // Always send all five keys, even the ones with zero reviews, so the
        // frontend can draw five bars without guessing.
        $counts = [];
        $total = 0;
        $starsAdded = 0;

        for ($star = 1; $star <= 5; $star++) {
            $countForThisStar = (int) ($countsByRating[$star] ?? 0);

            $counts[$star] = $countForThisStar;
            $total += $countForThisStar;
            $starsAdded += $countForThisStar * $star;
        }

        $averageRating = $total > 0 ? round($starsAdded / $total, 1) : null;

        return ApiResponse::ok('review_summary_fetched', 'Review summary fetched.', [
            'average_rating' => $averageRating,
            'total_reviews'  => $total,
            'counts'         => $counts,
        ]);
    }

    /**
     * POST /api/owner/gym/reviews/{reviewId}/reply
     * The owner answers one review in public.
     */
    public function reply(Request $request, int $reviewId): JsonResponse
    {
        $request->validate([
            'owner_reply' => ['required', 'string', 'max:1000'],
        ]);

        $gym = $request->user()->gym;
        if (!$gym) {
            return ApiResponse::badRequest('gym_not_found', 'Gym not found.');
        }

        $review = Review::find($reviewId);
        if (!$review) {
            return ApiResponse::badRequest('review_not_found', 'Review not found.');
        }

        // Never let an owner reply on another gym's review. Both sides are cast
        // to int first: the database driver can hand back gym_id as a string,
        // and a strict compare of "7" against 7 would reject the owner's own
        // review.
        if ((int) $review->gym_id !== (int) $gym->id) {
            return $this->forbidden('not_your_review', 'This review belongs to another gym.');
        }

        $review->update([
            'owner_reply' => $request->input('owner_reply'),
            'replied_at'  => now(),
        ]);

        $review->load(['user', 'booking']);

        return ApiResponse::ok('reply_saved', 'Reply saved.', [
            'review' => $this->format($review, $request),
        ]);
    }

    /**
     * POST /api/reviews
     * A traveller reviews a gym they actually paid to visit.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'gym_id'     => ['required', 'integer', 'exists:gyms,id'],
            'rating'     => ['required', 'integer', 'min:1', 'max:5'],
            'comment'    => ['nullable', 'string', 'max:1000'],
            'booking_id' => ['nullable', 'integer'],
        ]);

        $user = $request->user();
        $gymId = (int) $request->input('gym_id');

        // The right to review comes from a paid booking at that gym. If the
        // caller named a booking we use that one, otherwise we look for their
        // most recent paid booking there.
        $bookingQuery = Booking::where('user_id', $user->id)
            ->where('gym_id', $gymId)
            ->where('status', 'paid');

        if ($request->filled('booking_id')) {
            $bookingQuery->where('id', (int) $request->input('booking_id'));
        }

        $booking = $bookingQuery->orderByDesc('id')->first();

        if (!$booking) {
            return $this->forbidden(
                'no_paid_booking',
                'You can only review a gym you have paid to visit.'
            );
        }

        // One booking, one review.
        $alreadyReviewed = Review::where('booking_id', $booking->id)->exists();
        if ($alreadyReviewed) {
            return ApiResponse::conflict(
                'already_reviewed',
                'You have already reviewed this booking.'
            );
        }

        $review = Review::create([
            'gym_id'     => $gymId,
            'user_id'    => $user->id,
            'booking_id' => $booking->id,
            'rating'     => (int) $request->input('rating'),
            'comment'    => $request->input('comment'),
        ]);

        $review->load(['user', 'booking']);

        return ApiResponse::created('review_created', 'Thanks for the review.', [
            'review' => $this->format($review, $request),
        ]);
    }

    // ── Private ───────────────────────────────────────────────────────────────

    /**
     * One review, shaped for the frontend.
     */
    private function format(Review $review, Request $request): array
    {
        $reviewer = $review->user;

        return [
            'id'             => $review->id,
            'rating'         => $review->rating,
            'comment'        => $review->comment,
            'owner_reply'    => $review->owner_reply,
            'replied_at'     => $review->replied_at ? $review->replied_at->toIso8601String() : null,
            'booking_ref'    => $review->booking ? $review->booking->booking_ref : null,
            // ISO so the frontend can show "Today" / "2 days ago" itself.
            'created_at'     => $review->created_at->toIso8601String(),
            'reviewer_name'  => $reviewer ? $reviewer->name : 'Member',
            'reviewer_city'  => $reviewer ? $reviewer->home_city : null,
            'reviewer_avatar_url' => $this->avatarUrl($reviewer, $request),
        ];
    }

    /**
     * Same avatar URL rule as ProfileController: we store a path, the API
     * sends back a full URL.
     */
    private function avatarUrl($reviewer, Request $request): ?string
    {
        if (!$reviewer || !$reviewer->avatar) {
            return null;
        }

        return $request->getSchemeAndHttpHost() . Storage::url($reviewer->avatar);
    }

    /**
     * 403, in the same envelope every other response uses. ApiResponse has no
     * forbidden() helper yet and that file is shared, so it lives here.
     */
    private function forbidden(string $code, string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code'    => $code,
            'message' => $message,
            'errors'  => null,
        ], 403);
    }
}
