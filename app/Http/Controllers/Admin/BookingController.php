<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Gym;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Every booking on the platform, for the internal admin area.
 *
 * Read-only. Nothing here changes a booking — a traveller's pass and the money
 * behind it are not something to edit by hand from a web page.
 */
class BookingController extends Controller
{
    /** The values in the bookings.status enum. */
    private const STATUSES = ['pending', 'paid', 'cancelled', 'expired'];

    /**
     * GET /admin/bookings
     *
     * Newest first, filterable by status, gym and date range, plus a search box
     * for a booking reference or a traveller's phone number — which is what you
     * actually reach for when somebody writes in about one specific pass.
     *
     * The (status, created_at) index added in
     * 2026_12_15_000000_add_indexes_for_admin_lists covers the common case of
     * "paid bookings, newest first". booking_ref has its own unique index, so
     * searching by reference is a lookup rather than a scan; searching by phone
     * is a LIKE on users and is the slow path, which is why it only runs when
     * something is actually typed in the box.
     */
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $gymId  = $request->query('gym_id');
        $from   = $request->query('from');
        $to     = $request->query('to');
        $search = trim((string) $request->query('q'));

        $bookings = Booking::with(['user', 'gym', 'plan'])
            ->when(in_array($status, self::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($gymId, fn ($q) => $q->where('gym_id', $gymId))
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('booking_ref', $search)
                        ->orWhereHas('user', fn ($u) => $u->where('phone', 'like', $search . '%'));
                });
            })
            ->latest()
            ->paginate(50)
            ->withQueryString();

        // For the gym dropdown. A plain id => name list, which stays small
        // enough to load whole; revisit if the gym count ever gets large.
        $gyms = Gym::orderBy('name')->pluck('name', 'id');

        return view('admin.bookings.index', compact(
            'bookings', 'gyms', 'status', 'gymId', 'from', 'to', 'search'
        ));
    }
}
