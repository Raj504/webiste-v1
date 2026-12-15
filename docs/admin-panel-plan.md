# gymXpass platform admin panel — implementation plan

Status: **proposal, not built.** Nothing here has been implemented. It is for you to read and approve before any application code is written.

**Revision note (15 Dec 2026).** An earlier draft of this plan proposed a third `admin` role on `users.role`, admin API endpoints behind Sanctum, and a route group inside the Next.js frontend. That is all dropped. The panel is for one person — you — and it is being built as server-rendered Blade pages on the backend host, extending the admin group that already exists in `routes/web.php`. This revision reflects that decision, and it makes the plan much smaller: **no schema change, no new auth mechanism, no API work, and the frontend repo at `C:\frontend` is not touched at all.**

Written against `C:\xampp\htdocs\Gym\gym-website` (Laravel 9) as it stands today. A note on the root `CLAUDE.md` at `C:\xampp\htdocs\CLAUDE.md`: it describes a different Laravel codebase (Reportcard / Gateway V2) and does not apply to gymXpass. Everything below comes from reading this repository's own routes, models, migrations, services and CSS.

---

## 0. What exists today

**The admin area already exists and already works.** `routes/web.php`:

```php
Route::middleware('admin.auth')->prefix('admin')->group(function () {
    Route::get('/settlements', [SettlementController::class, 'index'])->name('admin.settlements');
    Route::post('/settlements/{settlement}/toggle-paid', [SettlementController::class, 'togglePaid'])->name('admin.settlements.toggle-paid');
});
```

Behind it sit three files that the new pages extend rather than replace:

- `app/Http/Middleware/AdminBasicAuth.php` — compares a shared username and password from `.env` (`ADMIN_USERNAME` / `ADMIN_PASSWORD`) using `hash_equals`. Registered as `admin.auth` in `Http\Kernel::$routeMiddleware`.
- `app/Http/Controllers/Admin/SettlementController.php` — list with a `?status=` filter, plus a toggle action.
- `resources/views/admin/settlements.blade.php` — 105 lines, a standalone HTML document pulling in `public/css/shared.css`.

Because the group lives in `routes/web.php`, it already runs inside the `web` middleware group: sessions, CSRF on POST, flash messages via `session('status')`. The settlements view already uses `@csrf` and a flash callout. New pages inherit all of that for free.

**The design system on this side is the dark one, not the chartreuse one.** `public/css/shared.css` is 2736 lines and defines its own tokens: `--brand: #FF5C1A` (orange), `--bg: #080808`, `--surface-1/2/3`, `--border-1/2`, `--text-primary: #f0ede8`, `--text-secondary`, `--text-muted`, semantic `--green/--blue/--yellow/--red`, radii `--r-sm` to `--r-xl`, and `--t-fast/base/slow`. It already ships every class the admin pages need: `.dash-layout`, `.sidebar` and its `sidebar__*` children, `.panel`, `.data-table`, `.chip`, `.pill` (`--green`, `--grey`), `.callout` (`--green`), `.t-display`, `.t-muted`, `.t-brand`, plus the `flex`/`gap-*`/`mb-*`/`mt-*` utilities the settlements view already leans on.

This is a dark theme with light text, so the chartreuse-on-white contrast problem does not exist here. `--brand` orange on `#080808` reads fine, and `.t-brand` is already used for payout amounts in the settlements table. **Do not import the frontend's `globals.css` tokens, and do not introduce chartreuse.** Two design systems in one stylesheet would be worse than either.

`resources/views/partials/gym-sidebar.blade.php` is the precedent for a Blade sidebar: a plain `<aside class="sidebar">` with emoji icons and `route()` links. The admin sidebar copies its shape.

**Gym approval does not actually exist.** `gyms.status` is `enum('pending', 'active', 'paused')` defaulting to `pending`, and every public read filters on it — `NearbyGymController`, `FeaturedGymController` and `GymController::show` all require `status = 'active'`. The gate is built. But `App\Services\Auth\RegisterService::registerOwner()` hard-codes `'status' => 'active'` when it creates the gym, while the API response it returns says *"Gym registered! We will verify your listing within 24 hours."* Nobody verifies anything. Every gym that signs up is live on the marketplace immediately. This is the strongest reason to build the panel, and the one change that must not ship before there is a queue to work.

**What the data model can and cannot support** — see section 3. Short version: gyms, bookings and settlements are fully there; reviews have no moderation state at all; coverage areas are not in the database; there are no aggregate queries for analytics.

---

## 1. Who the admin is

**Decided: nobody new. Keep `AdminBasicAuth` and the shared `.env` credentials. No `admin` role, no admins table, no flag, no migration.**

You are the only operator, the mechanism already exists and already guards real money, and the whole point of building on this side is to not pay for a second identity system. The earlier draft's argument for a third role only made sense when the panel was going to be a Sanctum-authenticated API consumed by the Next app; on the Blade side it buys nothing and costs a schema change to `users.role` and `otp_codes.role`, both of which are MySQL enums needing a raw `ALTER TABLE` because this project has no `doctrine/dbal`.

What this costs, stated plainly so it is a choice and not an accident:

- **No record of who did what.** With one shared credential there is no user id to attach to an action. Fine for one person. The moment a second person needs access, this breaks, and that is the point at which the role-based plan from the earlier draft becomes worth its cost.
- **No logout.** Browsers hold basic-auth credentials for the rest of the browser session. For a solo operator on their own machine, acceptable.
- **The credential is in `.env`,** so it is as safe as the server is. It is not hashed anywhere, because there is nothing to hash it against.

One thing the middleware already gets right: if either env var is missing or empty it denies everything, rather than letting a blank password through. It fails closed. Keep that behaviour when touching the file.

---

## 2. Access control

### The gate

`admin.auth` on the route group, exactly as now, applied to the group and never per route. Every new admin page and every new admin action goes inside that one group. There is no admin URL outside it.

Because this is server-rendered Blade, the middleware *is* the whole boundary — there is no second client-side guard to get confused about, and no token to leak. That is the real simplification of building here instead of in the Next app.

### Three things to fix about the gate while we are here

These are small, and they matter more once the panel can change gym status and mark money paid, not just display things.

**HTTPS is mandatory, and nothing in this codebase currently enforces it.** Basic auth sends the username and password, base64-encoded (which is encoding, not encryption), on *every single request* to the admin area. Over plain HTTP those credentials travel in the clear, repeatedly, and anyone on the network path can read them. There is no `URL::forceScheme('https')` in any service provider and `SESSION_SECURE_COOKIE` is left to the environment. Before the panel grows any destructive action, confirm the Webeyesoft host terminates TLS and redirects HTTP to HTTPS for this domain, and set `SESSION_SECURE_COOKIE=true`. If the host cannot guarantee HTTPS, do not add the gym-status or mark-paid actions to this panel until it can.

**There is no brute-force protection.** `routes/web.php` is not in the `api` middleware group, so `throttle:api` never applies to it, and `AdminBasicAuth` has no rate limiting of its own. An attacker can guess the password as fast as the server will answer. Add `throttle:20,1` to the admin group alongside `admin.auth` — twenty requests a minute is generous for one human clicking around and useless for a password guesser.

**Pick a strong password.** With no rate limit today and no account lockout ever, the password is the only thing standing between the internet and a page that can mark payouts paid. A long random string from a password manager, not a memorable one.

None of these three changes anything about how the panel works; they are the cost of the panel being reachable from the internet.

---

## 3. What the panel does, and whether the backend can back it

Honest column: "Data" means the tables and columns already exist. Since this is Blade, a controller reads Eloquent directly — there is no separate API layer to build, so the only question per area is whether the data is there.

| Area | Data exists? | Work needed |
| --- | --- | --- |
| Gym approval / verification | **Yes** | Controller + view + a status action. `RegisterService` default changed from `active` to `pending`. No schema change. |
| Payouts | **Yes** | **Already built.** The existing settlements page does this. |
| Bookings oversight | **Yes** | Controller + view, plus one index migration. |
| Users and owners | **Partly** | Listing is easy. There is no suspended or banned state anywhere. |
| Reviews moderation | **No** | `reviews` has no moderation column at all. Needs `hidden_at` plus filtering in two places. |
| Coverage areas / cities | **No** | Not in the database. Hardcoded in two frontend files. |
| Platform analytics | **No** | No aggregate queries exist. |

### Area by area

**Gym approval — the reason to build this.** The data model is already shaped for it and the public endpoints already honour it, so this is a controller, a view, and one POST action.

- `GET /admin/gyms` — paginated list with a `?status=pending|active|paused` chip filter, mirroring how the settlements page does its filter. Eager-load the owner (`Gym::with('owner')`) so a 50-row page is two queries, not fifty-one.
- `GET /admin/gyms/{gym}` — one gym with everything needed to judge it: owner name and contact, address, coordinates, monthly rate and the derived `pricing`, the photos (`$gym->photoUrls()`), amenities, operating hours.
- `POST /admin/gyms/{gym}/status` — sets one of the three existing enum values, `@csrf` protected, redirecting back with a flash callout like the settlements toggle does.

Then the separate product change: flip `RegisterService::registerOwner()` to create gyms as `pending`. **This needs your explicit yes, because from the moment it lands a gym that signs up is invisible on the marketplace until you approve it.** It must not ship before the queue page works. Existing gym rows are not touched — no backfill, no mass status change, nothing written to live data.

Worth knowing: the signup API response already promises verification within 24 hours, so this change makes the product honest rather than changing what owners were told.

**Payouts — already done.** The settlements page does exactly this job: the full money breakdown, the commission percentage at time of booking, the UPI snapshot, the paid flag and timestamp, and a checkbox that calls `Settlement::markAsPaid()`. Nothing to build. Two small improvements worth folding in when the panel grows a shared layout:

- `settlements.payout_status` and `created_at` are unindexed, and `index()` runs a `COUNT` and a `SUM` over `payout_status = 'pending'` on every page load. An index on `(payout_status, created_at)` is overdue regardless of this plan.
- The page is a standalone HTML document. When the shared admin layout lands (section 4), it should extend that instead, so there is one sidebar and not two copies of a `<head>`.

Deliberate non-goal, inherited from the owner-facing routes' own comment: nothing here *moves* money. Marking a settlement paid records that a human sent a UPI transfer.

**Bookings oversight.** All the data is there — `bookings` holds `booking_ref`, dates, amount, status, and the Razorpay order and payment ids. A `GET /admin/bookings` page with filters on status, gym and date range, eager-loading user, gym and plan.

One caveat for the scale rule: `bookings` indexes `razorpay_order_id` and `razorpay_payment_id` and gets indexes on its foreign keys, but `status` and `created_at` have none. A filtered, date-sorted admin list over a large table would scan. Add `(status, created_at)` — and `(gym_id, created_at)` if a per-gym view gets built — in the same migration, before the page ships.

**Users and owners.** Listing and searching is easy: `GET /admin/users` with a role filter and a name/phone/email search. What does not exist is any notion of suspension. `users` has soft deletes, so "remove this account" is technically possible, but soft-deleting an owner is crude — their gym rows stay, their bookings stay, and nothing in the app treats a soft-deleted user specially. A real suspended state needs a new column plus every auth path checking it.

I would not build suspension. Pausing a gym (`status = 'paused'`) already achieves the thing you would actually want most of the time, which is taking a bad listing off the marketplace without destroying anything.

**Reviews moderation — cannot be built today.** Flagging this honestly: the `reviews` table has `rating`, `comment`, `owner_reply`, `replied_at` and nothing else. No hidden flag, no reported-by, no moderation log. Deleting the row is the only action currently possible.

Hiding a review means adding a column (`hidden_at` is enough) and then changing **both** `ReviewController::publicIndex` and `ReviewController::summary` to exclude hidden rows. Miss the second one and a hidden review still moves the public star average, which is worse than not hiding it at all. Small, contained backend work — but it is backend work, and no admin page should be drawn for it before the column and the filtering exist.

**Coverage areas / cities — not in the database.** `COVERAGE_AREAS` is a hardcoded array in `C:\frontend\store\actions\gymAction.ts`, duplicated again in `app\sitemap.ts`. The `/gyms/nearby` endpoint caps its radius, so the frontend merges several hardcoded pockets to cover a city. Adding a city today means editing both files and redeploying the frontend; forget one and that city's gyms never appear in search.

Making it admin-editable needs a `coverage_areas` table, a public read endpoint, admin CRUD, **and changes in the frontend repo** — which is the one thing this plan otherwise avoids entirely. Most expensive item, least urgent payoff. Later, or never.

**Platform analytics — out of scope.** No aggregate queries exist, and the owner-facing analytics page in the Next app is still invented figures behind a visible "Sample data" notice. A platform-wide version needs its own query work and its own indexes. Counting rows in the approval queue and summing pending payouts covers what one operator actually needs, and both come free with the pages above.

---

## 4. Where it lives and how it is put together

Everything inside this repository, under the existing admin group.

```
routes/web.php                              — add routes to the existing admin.auth group
app/Http/Controllers/Admin/GymController.php      — new (name it AdminGymController or keep
                                                     the Admin\ namespace; the namespace
                                                     already distinguishes it from the
                                                     public App\Http\Controllers\GymController)
app/Http/Controllers/Admin/BookingController.php  — phase 2
resources/views/admin/layout.blade.php      — new: <head>, shared.css, sidebar, @yield('content')
resources/views/admin/partials/sidebar.blade.php  — new, shaped like partials/gym-sidebar.blade.php
resources/views/admin/gyms/index.blade.php  — new
resources/views/admin/gyms/show.blade.php   — new
resources/views/admin/settlements.blade.php — existing; later rewritten to @extends the layout
```

The naming collision is worth a comment in the file: `App\Http\Controllers\GymController` already exists as the public one. The `Admin\` namespace keeps them apart, the same way `Admin\SettlementController` already sits beside nothing else of that name.

**The layout.** The current settlements view is a standalone HTML document with an inline `max-width:1200px` wrapper and no sidebar. With more than one page there needs to be a `resources/views/admin/layout.blade.php` holding the `<head>`, the `shared.css` link and a sidebar, with pages doing `@extends('admin.layout')` and `@section('content')`. Build the layout as part of phase 1 and move settlements onto it in the same phase — it is a ten-minute change and it stops the duplication before there are three copies of it.

**Styling rules, so nothing drifts:**

- `public/css/shared.css` and its existing classes only. `.panel` for cards, `.data-table` for tables, `.chip` for filters, `.pill` for statuses, `.callout` for flash messages.
- Its tokens only — `--brand`, `--bg`, `--surface-1/2/3`, `--border-1/2`, `--text-primary/secondary/muted`, `--green/--blue/--yellow/--red`, `--r-*`, `--t-fast`. No new tokens, no chartreuse, nothing from the frontend's `globals.css`.
- The settlements view sets a handful of one-off sizes inline (`font-size:12px`, `font-family:var(--font-mono)` for booking refs). Follow the same habit rather than growing a second stylesheet. If a pattern repeats across three pages, then it earns a class in `shared.css`.
- Emoji for sidebar icons, matching `partials/gym-sidebar.blade.php`. No icon library on this side.

**What is deliberately not here:** no JavaScript framework, no build step, no API endpoints, no Sanctum, and no changes in `C:\frontend` — not `middleware.ts`, not `utils/session.ts`, not a single file. Plain forms posting to Laravel with `@csrf`, redirecting back with a flash message, exactly like the toggle that already works.

---

## 5. Phasing

### Phase 1 — the approval queue

The smallest useful thing. It closes the gap where every gym that signs up goes live unchecked.

1. `throttle:20,1` added to the admin route group, and HTTPS confirmed on the host (section 2).
2. `resources/views/admin/layout.blade.php` and `admin/partials/sidebar.blade.php`.
3. `resources/views/admin/settlements.blade.php` rewritten to `@extends` the new layout — same output, no duplicated `<head>`.
4. `Admin\GymController` with `index`, `show` and `updateStatus`, plus the three routes in the existing group.
5. `admin/gyms/index.blade.php` (status chips, owner eager-loaded) and `admin/gyms/show.blade.php` (full detail with approve / pause / activate).
6. **Separately, and only with your explicit approval:** `RegisterService::registerOwner()` creates gyms as `pending`. No backfill, no change to existing rows.

Nothing in phase 1 needs a migration.

### Phase 2 — bookings oversight

7. Index migration: `(status, created_at)` on `bookings`, `(payout_status, created_at)` on `settlements`.
8. `Admin\BookingController` plus `admin/bookings/index.blade.php`, with filters and eager-loaded relations.

### Phase 3 — only if it is actually hurting

9. `reviews.hidden_at`, filtering in **both** `ReviewController::publicIndex` and `ReviewController::summary`, and an `admin/reviews` page.
10. `admin/users` listing with a role filter and search.

Worth doing when there is a bad review or a bad account you actually need to deal with. Until then it is a page for a problem you do not have.

### Later, or never

Coverage areas as a table with admin CRUD (needs frontend changes too); platform analytics; automated payouts; a real admin identity with a per-person login and an audit trail — that last one is what to build the day a second person needs access, and the earlier draft of this plan is the sketch for it.

---

## 6. Rules this plan holds itself to

- **No database writes without permission.** Nothing here runs an update or delete against live data on its own. The one behaviour change for real gyms — making new signups `pending` — is called out separately and waits for an explicit yes. No backfill is proposed anywhere.
- **Every list is indexed and eager-loaded.** The `bookings` and `settlements` indexes land before the pages that need them. Every list eager-loads its relations, so a 50-row page is a handful of queries rather than 150.
- **Simple enough to read in one pass.** One middleware with one comparison, one controller per area, one Blade view per page, plain forms. No policies, no gates, no permission system, no base admin controller.
- **No UI over data that does not exist.** Reviews moderation, user suspension, coverage areas and platform analytics are each marked as needing backend work first, rather than drawn as pages that would show invented figures.
- **One design system on this side.** `shared.css` as it stands. The frontend's chartreuse tokens stay in the frontend.

---

## Open questions for you

1. **Approval gate:** do you want new gyms to land as `pending` and stay invisible until you approve them? That is the point of phase 1, but it changes signup behaviour for real gyms, so it ships only on your word and only after the queue page works.
2. **Reject vs pause:** when you turn a gym down, should its status become `paused` — which already exists and needs no schema change — or do you want a distinct `rejected` value?
3. **HTTPS on the Webeyesoft host:** is the admin domain served over HTTPS with an HTTP redirect? I need to know before adding the status and mark-paid actions, for the reason in section 2.
4. **Scope of phase 1:** approval queue only, or do you also want the bookings list in the first slice? Bookings needs one index migration, so it is slightly more than a page.
