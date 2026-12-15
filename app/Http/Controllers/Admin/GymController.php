<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Gym;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Gym listings, for the internal admin area.
 *
 * Note the namespace: App\Http\Controllers\GymController is the public one that
 * serves the marketplace. This is a different class with the same short name.
 *
 * This is NOT an approval queue. RegisterService creates every gym as 'active',
 * so a gym is already live on the marketplace by the time it appears here. The
 * job of these pages is the other direction: find a listing that turns out to
 * be wrong and pause it.
 */
class GymController extends Controller
{
    /**
     * The statuses an admin may set. 'pending' is in the gyms.status enum but
     * nothing ever produces it, so it is deliberately not offered here — see
     * docs/admin-panel-plan.md.
     */
    private const SETTABLE_STATUSES = ['active', 'paused'];

    /**
     * GET /admin/gyms
     *
     * Every gym, newest first, so a fresh signup is at the top. ?status=active
     * or ?status=paused filters the list; anything else shows everything.
     *
     * withCount('images') instead of loading the photos: the list only needs
     * the number, and a gym with no photos is the clearest sign of a listing
     * that needs a look. The index added in
     * 2026_12_15_000000_add_indexes_for_admin_lists covers
     * (status, created_at), which is exactly what this query asks for.
     */
    public function index(Request $request): View
    {
        $status = $request->query('status');

        $gyms = Gym::with('owner')
            ->withCount('images')
            ->when(in_array($status, self::SETTABLE_STATUSES, true), fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(50)
            ->withQueryString();

        $activeCount = Gym::where('status', 'active')->count();
        $pausedCount = Gym::where('status', 'paused')->count();

        return view('admin.gyms.index', compact('gyms', 'status', 'activeCount', 'pausedCount'));
    }

    /**
     * GET /admin/gyms/{gym}
     *
     * Everything needed to judge one listing: who owns it, where it is, what it
     * charges, what it looks like, and when it is open.
     */
    public function show(Gym $gym): View
    {
        $gym->load(['owner', 'images', 'amenities', 'operatingHours', 'plans']);

        return view('admin.gyms.show', compact('gym'));
    }

    /**
     * POST /admin/gyms/{gym}/status
     *
     * Pauses a live gym, or puts a paused one back. Pausing takes it straight
     * out of search, off the featured list, and makes its public detail page
     * 404 — NearbyGymController, FeaturedGymController and the public
     * GymController all require status = 'active'.
     */
    public function updateStatus(Request $request, Gym $gym): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:' . implode(',', self::SETTABLE_STATUSES)],
        ]);

        $gym->update(['status' => $validated['status']]);

        $message = $validated['status'] === 'paused'
            ? $gym->name . ' is paused and no longer appears on the marketplace.'
            : $gym->name . ' is live on the marketplace again.';

        return redirect()
            ->route('admin.gyms.show', $gym)
            ->with('status', $message);
    }
}
