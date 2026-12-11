<?php
// app/Http/Controllers/Api/NearbyGymController.php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\NearbyGymRequest;
use App\Models\Gym;
use App\Helpers\ApiResponse;

class NearbyGymController extends Controller
{
    public function index(NearbyGymRequest $request)
    {
        $lat    = $request->lat;
        $lng    = $request->lng;
        $radius = $request->input('radius', 5);

        $gyms = Gym::selectRaw("
                *,
                ROUND(
                  6371 * acos(
                    GREATEST(-1, LEAST(1,
                      cos(radians(?)) * cos(radians(lat))
                      * cos(radians(lng) - radians(?))
                      + sin(radians(?)) * sin(radians(lat))
                    ))
                  ), 2
                ) AS distance_km
            ", [$lat, $lng, $lat])
            // Eager loaded: the card shows today's hours and the amenity
            // chips, and a lazy load here would be one extra query per gym.
            ->with(['operatingHours', 'amenities', 'images'])
            // Two subqueries inside this same query, so the rating on every
            // card costs no extra round trip and no N+1. Both filter on
            // gym_id, the leading column of the reviews index.
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->where('status', 'active')
            ->having('distance_km', '<=', $radius)
            ->orderBy('distance_km')
            ->get()
            ->map(fn($gym) => [
                'id'           => $gym->id,
                'name'         => $gym->name,
                'address_text' => $gym->address_text,
                'lat'          => (float) $gym->lat,
                'lng'          => (float) $gym->lng,
                'city'         => $gym->city,
                'area'         => $gym->area,
                'distance_km'  => (float) $gym->distance_km,
                'monthly_rate' => (int) $gym->monthly_rate,

                // Null and 0 when nobody has reviewed yet — never a made-up
                // score on a search card.
                'average_rating' => $gym->reviews_avg_rating != null
                    ? round((float) $gym->reviews_avg_rating, 1)
                    : null,
                'reviews_count'  => (int) $gym->reviews_count,

                // Search cards show the cover photo, so send the whole list
                // here too — it is one eager-loaded query for all gyms.
                'photos'       => $gym->photoUrls(),

                'amenities' => $gym->amenities->map(fn($amenity) => [
                    'id'   => $amenity->id,
                    'name' => $amenity->name,
                    'icon' => $amenity->icon,
                ])->values(),

                'operating_hours' => $gym->operatingHours->map(fn($hour) => [
                    'day'    => $hour->day,
                    'open'   => $hour->open_time,
                    'close'  => $hour->close_time,
                    'closed' => (bool) $hour->is_closed,
                ])->values(),

                'pricing'      => [
                    'per_day' => (int) round($gym->monthly_rate * 0.10),
                    '3_days'  => (int) round($gym->monthly_rate * 0.25),
                    '7_days'  => (int) round($gym->monthly_rate * 0.50),
                    'monthly' => (int) $gym->monthly_rate,
                ],
            ]);

        return ApiResponse::ok(
            'gyms_found',
            'Nearby gyms fetched successfully.',
            [
                'count'      => $gyms->count(),
                'radius_km'  => (float) $radius,
                'gyms'       => $gyms,
            ]
        );
    }
}