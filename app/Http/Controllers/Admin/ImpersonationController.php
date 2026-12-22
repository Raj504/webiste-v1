<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminImpersonation;
use App\Models\Gym;
use App\Services\Admin\ImpersonationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Log in as owner": lets the customer success team open a gym owner's
 * account on the website to see what the owner sees, and keeps a log of it.
 *
 * What the team gets is a 60 minute session, view only unless they ticked
 * "Allow changes" on the button. See ImpersonationGuard for how that is
 * enforced.
 */
class ImpersonationController extends Controller
{
    /** Remembers the name typed last time, so it is not typed on every visit. */
    private const NAME_SESSION_KEY = 'admin_operator_name';

    public function __construct(private ImpersonationService $impersonations)
    {
    }

    /**
     * POST /admin/gyms/{gym}/impersonate
     *
     * Writes the log row, then sends the browser to the website with a
     * one-time code. A POST and not a link, so nothing can start this by
     * getting an admin to click a URL (the CSRF token covers it).
     */
    public function store(Request $request, Gym $gym): RedirectResponse
    {
        $validated = $request->validate([
            'admin_name' => ['required', 'string', 'max:100'],
            'reason'     => ['required', 'string', 'min:5', 'max:500'],
            // The "Allow changes" checkbox. Not ticked = not sent = view only.
            'allow_changes' => ['nullable', 'boolean'],
        ]);

        $owner = $gym->owner;

        if ($owner === null || $owner->role !== 'owner') {
            return redirect()
                ->route('admin.gyms.show', $gym)
                ->withErrors(['admin_name' => 'This gym has no owner account to open.']);
        }

        $adminName = trim($validated['admin_name']);
        $request->session()->put(self::NAME_SESSION_KEY, $adminName);

        $code = $this->impersonations->start(
            $gym,
            $owner,
            $adminName,
            trim($validated['reason']),
            !$request->boolean('allow_changes'),
            $request,
        );

        $websiteUrl = rtrim(config('app.frontend_url'), '/') . '/impersonate?code=' . $code;

        // redirect()->away because the website is a different origin from
        // this panel.
        return redirect()->away($websiteUrl);
    }

    /**
     * GET /admin/impersonations
     *
     * The log, newest first, optionally for one gym. The (gym_id, created_at)
     * and created_at indexes from the table's migration cover both.
     */
    public function index(Request $request): View
    {
        $gymId = $request->query('gym_id');

        $visits = AdminImpersonation::query()
            ->when($gymId, fn ($q) => $q->where('gym_id', $gymId))
            ->latest()
            ->paginate(50)
            ->withQueryString();

        return view('admin.impersonations.index', compact('visits', 'gymId'));
    }
}
