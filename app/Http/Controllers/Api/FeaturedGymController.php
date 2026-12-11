<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Gym;
use App\Models\GymPlan;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Featured gyms for the public homepage.
 *
 * Public on purpose — no auth. It sends only what a gym card shows, so no
 * qr_token and no upi_id, same rule as the public gym detail endpoint.
 *
 * Read-only. Nothing here writes to the database.
 */
class FeaturedGymController extends Controller
{
    /**
     * How many gyms the homepage grid shows.
     */
    private const LIMIT = 4;

    /**
     * How many amenity chips fit on a card.
     */
    private const AMENITY_LIMIT = 3;

    /**
     * GET /api/gyms/featured
     */
    public function index(): JsonResponse
    {
        // One query for the gyms, plus one eager-load query per relation for
        // the whole set. No per-gym queries anywhere (no N+1).
        $gyms = Gym::where('status', 'active')
            ->with([
                'images',
                'amenities',
                'operatingHours',
                // Only enabled plans — a disabled plan's price must never
                // reach a card.
                'plans' => function ($query) {
                    $query->where('is_enabled', true);
                },
            ])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            // Best rated first. MySQL sorts NULL last on a DESC order, so
            // gyms with no reviews yet fall to the bottom on their own.
            ->orderByDesc('reviews_avg_rating')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();

        $cards = [];
        foreach ($gyms as $gym) {
            $cards[] = $this->format($gym);
        }

        return ApiResponse::ok('featured_gyms_fetched', 'Featured gyms fetched.', [
            'gyms'  => $cards,
            'stats' => $this->platformStats(),
        ]);
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function format(Gym $gym): array
    {
        return [
            'id'              => $gym->id,
            'name'            => $gym->name,
            'city'            => $gym->city,
            'area'            => $gym->area,

            // Cover photo is the first image in display order. Null when the
            // owner has not uploaded any — the card uses its own colour block.
            'cover_photo'     => $gym->images->isNotEmpty()
                ? $gym->images->first()->url()
                : null,

            'price'           => $this->resolvePrice($gym->plans),
            'today_hours'     => $this->todayHours($gym),
            'amenities'       => $this->topAmenities($gym),

            // Null, not 0, when nobody has reviewed this gym yet — the card
            // then hides its rating badge instead of showing a zero score.
            'average_rating'  => $gym->reviews_avg_rating != null
                ? round((float) $gym->reviews_avg_rating, 1)
                : null,
            'reviews_count'   => (int) $gym->reviews_count,
        ];
    }

    /**
     * Which price a card shows, from the gym's real enabled plans.
     *
     * The plans table is uneven: some gyms sell a 1-day pass, some only sell
     * a 10-day or monthly pass, and some have no plans at all. So:
     *
     *   1. Prefer the cheapest single-day pass.
     *   2. Otherwise show the cheapest enabled plan, labelled with its real
     *      duration, so "10-day pass ₹350" instead of pretending ₹350 buys
     *      one day.
     *   3. No enabled plan at all means no price. We return null and the card
     *      leaves the price out.
     *
     * A day rate is never calculated by dividing a longer pass.
     */
    private function resolvePrice(Collection $enabledPlans): ?array
    {
        if ($enabledPlans->isEmpty()) {
            return null;
        }

        // Note the column is `unit`, not `duration_unit`.
        $singleDayPlans = $enabledPlans->filter(function (GymPlan $plan) {
            return $plan->unit === 'day' && $plan->duration === 1;
        });

        $plan = $singleDayPlans->isNotEmpty()
            ? $singleDayPlans->sortBy('price')->first()
            : $enabledPlans->sortBy('price')->first();

        $isDayPass = $plan->unit === 'day' && $plan->duration === 1;

        return [
            'amount'      => (int) $plan->price,
            // What the card prints above the amount.
            'label'       => $isDayPass
                ? 'Day pass'
                : $plan->duration . '-' . $plan->unit . ' pass',
            'duration'    => (int) $plan->duration,
            'unit'        => $plan->unit,
            // Lets the frontend be careful with wording without re-deriving it.
            'is_day_pass' => $isDayPass,
        ];
    }

    /**
     * Today's opening hours, or null when the owner has not set a row for
     * today. The `day` column holds a full English day name like "Monday",
     * so we compare case-insensitively against today's name.
     */
    private function todayHours(Gym $gym): ?array
    {
        $todayName = strtolower(now()->format('l'));

        $hour = $gym->operatingHours->first(function ($row) use ($todayName) {
            return strtolower($row->day) === $todayName;
        });

        if ($hour == null) {
            return null;
        }

        return [
            'day'    => $hour->day,
            'open'   => $hour->open_time,
            'close'  => $hour->close_time,
            'closed' => (bool) $hour->is_closed,
        ];
    }

    private function topAmenities(Gym $gym): array
    {
        $amenities = [];

        foreach ($gym->amenities->take(self::AMENITY_LIMIT) as $amenity) {
            $amenities[] = [
                'id'   => $amenity->id,
                'name' => $amenity->name,
                'icon' => $amenity->icon,
            ];
        }

        return $amenities;
    }

    /**
     * The numbers in the homepage hero strip. All four are SQL aggregates —
     * no rows are loaded into PHP to be counted there.
     */
    private function platformStats(): array
    {
        $activeGyms = Gym::where('status', 'active')->count();

        // Cities are typed by owners, so "Dehradun" and "dehradun" would
        // otherwise count twice.
        $cities = Gym::where('status', 'active')
            ->distinct()
            ->count(DB::raw('LOWER(city)'));

        // Someone who has actually paid for and used a pass.
        $travelersTrained = Booking::where('status', 'paid')
            ->distinct()
            ->count('user_id');

        $reviewsCount  = Review::count();
        $averageRating = Review::avg('rating');

        return [
            'active_gyms'       => (int) $activeGyms,
            'cities'            => (int) $cities,
            'travelers_trained' => (int) $travelersTrained,
            'reviews_count'     => (int) $reviewsCount,
            // Null when there are no reviews at all, so the hero drops the
            // "avg gym rating" line instead of printing a made-up score.
            'average_rating'    => $averageRating != null
                ? round((float) $averageRating, 1)
                : null,
        ];
    }
}
