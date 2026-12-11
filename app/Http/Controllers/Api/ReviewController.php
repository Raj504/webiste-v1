<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Gym;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Gym reviews.
 *
 * Three audiences in one controller:
 *  - anyone, logged in or not, reads a gym's public review list
 *  - any logged-in user leaves or edits their own review, one per gym,
 *    whether or not they ever booked that gym (the Google rule)
 *  - the gym owner reads the dashboard list + summary and posts replies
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

        return ApiResponse::ok(
            'review_summary_fetched',
            'Review summary fetched.',
            $this->ratingSummary($gym->id)
        );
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
     * GET /api/gyms/{gymId}/reviews
     * The public list anyone browsing a gym page sees. No token needed.
     *
     * This payload is hand-built on purpose. A reviewer's phone number and
     * email address live on the same user row as their name, and this endpoint
     * is open to the whole internet, so only the fields listed in
     * formatPublic() ever leave the server — the same discipline GymController
     * uses when it withholds qr_token and upi_id.
     */
    public function publicIndex(Request $request, int $gymId): JsonResponse
    {
        $gym = Gym::where('status', 'active')->find($gymId);
        if (!$gym) {
            return ApiResponse::badRequest('gym_not_found', 'Gym not found.');
        }

        // with() loads every reviewer in one extra query instead of one query
        // per row (no N+1). The sort matches the (gym_id, created_at) index,
        // and the id is a tiebreaker so paging never repeats a review.
        //
        // Only id, name and avatar are selected. The reviewer's phone number
        // and email address live on the same users row, and this endpoint is
        // open to the whole internet, so they are never even read.
        $page = $gym->reviews()
            ->with('user:id,name,avatar')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        $reviews = [];
        foreach ($page->items() as $review) {
            $reviews[] = $this->formatPublic($review, $request);
        }

        return ApiResponse::ok('gym_reviews_fetched', 'Reviews fetched.', [
            'reviews'    => $reviews,
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'per_page'     => $page->perPage(),
                'total'        => $page->total(),
            ],
            'summary'    => $this->ratingSummary($gym->id),

            // When the caller happens to send a valid token we also hand back
            // their own review, so the page can prefill the edit form without
            // hunting for it across pages. Null for a visitor who is logged
            // out or has not reviewed this gym.
            'my_review'  => $this->myReviewFor($gym->id, $request),
        ]);
    }

    /**
     * POST /api/reviews
     * Any logged-in user reviews any gym, once per gym.
     *
     * There is deliberately no booking requirement: reviews are open, the way
     * Google reviews are. A booking is only attached when one happens to
     * exist, as a bit of extra context for the owner.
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

        // One review per user per gym. The database enforces this too, with a
        // unique index on (gym_id, user_id); this check is here so the user
        // gets a clear message instead of a 500.
        $existingReview = Review::where('gym_id', $gymId)
            ->where('user_id', $user->id)
            ->first();

        if ($existingReview) {
            return ApiResponse::conflict(
                'already_reviewed',
                'You have already reviewed this gym. Edit that review instead.'
            );
        }

        $review = Review::create([
            'gym_id'     => $gymId,
            'user_id'    => $user->id,
            'booking_id' => $this->findBookingIdFor($gymId, $request),
            'rating'     => (int) $request->input('rating'),
            'comment'    => $request->input('comment'),
        ]);

        $review->load(['user', 'booking']);

        return ApiResponse::created('review_created', 'Thanks for the review.', [
            'review' => $this->format($review, $request),
        ]);
    }

    /**
     * PUT /api/reviews/{reviewId}
     * A user rewrites their own review. Nobody else can touch it.
     *
     * The owner's reply is left alone on purpose — editing your review does
     * not wipe the gym's answer to it.
     */
    public function update(Request $request, int $reviewId): JsonResponse
    {
        $request->validate([
            'rating'  => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $review = Review::find($reviewId);
        if (!$review) {
            return ApiResponse::badRequest('review_not_found', 'Review not found.');
        }

        // Both sides cast to int first: the database driver can hand back
        // user_id as a string, and a strict compare of "2" against 2 would
        // lock a user out of their own review.
        if ((int) $review->user_id !== (int) $request->user()->id) {
            return $this->forbidden('not_your_review', 'You can only edit your own review.');
        }

        $review->update([
            'rating'  => (int) $request->input('rating'),
            'comment' => $request->input('comment'),
        ]);

        $review->load(['user', 'booking']);

        return ApiResponse::ok('review_updated', 'Review updated.', [
            'review' => $this->format($review, $request),
        ]);
    }

    // ── Private ───────────────────────────────────────────────────────────────

    /**
     * Average, total and per-star counts for one gym.
     *
     * One grouped query gives the per-star counts; the total and the average
     * are then worked out from those five numbers in PHP, so we never hit the
     * database five more times. Filtering on gym_id uses the leading column of
     * the (gym_id, created_at) index.
     */
    private function ratingSummary(int $gymId): array
    {
        $countsByRating = Review::where('gym_id', $gymId)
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

        return [
            // Null, never 0, when there are no reviews: zero stars would read
            // as a terrible gym rather than as "nobody has reviewed yet".
            'average_rating' => $total > 0 ? round($starsAdded / $total, 1) : null,
            'total_reviews'  => $total,
            'counts'         => $counts,
        ];
    }

    /**
     * The caller's own review of this gym, or null.
     *
     * Used on the public endpoint, which has no auth middleware, so there may
     * be no user at all. auth('sanctum')->user() returns null in that case
     * instead of throwing — the same optional-auth trick GymController@show
     * uses. One indexed lookup on (gym_id, user_id).
     */
    private function myReviewFor(int $gymId, Request $request): ?array
    {
        $viewer = auth('sanctum')->user();
        if ($viewer == null) {
            return null;
        }

        // Same three columns as the public list — no phone, no email.
        $review = Review::where('gym_id', $gymId)
            ->where('user_id', $viewer->id)
            ->with('user:id,name,avatar')
            ->first();

        if (!$review) {
            return null;
        }

        return $this->formatPublic($review, $request);
    }

    /**
     * The booking to attach to a new review, if the user has one.
     *
     * A booking is not required any more and does not gate anything. We still
     * record one when it exists, because it tells the owner this reviewer
     * really did come in.
     *
     * It must be a PAID booking of this user at this gym, and nothing else.
     * The owner's dashboard prints "Verified booking" from this field, and the
     * caller picks booking_id themselves, so letting a pending or cancelled
     * booking through would stamp "verified" on a visit that never happened.
     */
    private function findBookingIdFor(int $gymId, Request $request): ?int
    {
        $bookingQuery = Booking::where('user_id', $request->user()->id)
            ->where('gym_id', $gymId)
            ->where('status', 'paid');

        // A booking the caller named is still only used when it is one of
        // their own paid bookings at this gym.
        if ($request->filled('booking_id')) {
            $bookingQuery->where('id', (int) $request->input('booking_id'));
        }

        $booking = $bookingQuery->orderByDesc('id')->first();

        return $booking ? (int) $booking->id : null;
    }

    /**
     * One review, shaped for the public gym page.
     *
     * Only these fields leave the server. No phone number, no email address,
     * no user id, no booking reference — this endpoint needs no token, so
     * anything extra here would be a leak.
     */
    private function formatPublic(Review $review, Request $request): array
    {
        $reviewer = $review->user;

        return [
            'id'          => $review->id,
            'rating'      => $review->rating,
            'comment'     => $review->comment,
            'owner_reply' => $review->owner_reply,
            // ISO so the frontend can show "Today" / "2 days ago" itself.
            'created_at'  => $review->created_at->toIso8601String(),
            'reviewer_name'       => $reviewer ? $reviewer->name : 'Member',
            'reviewer_avatar_url' => $this->avatarUrl($reviewer, $request),
        ];
    }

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
