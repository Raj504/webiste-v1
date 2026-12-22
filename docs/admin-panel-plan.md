# GymXpass platform admin panel — implementation plan

Status: **phase 1 is built** (commit `13420d0`, 15 Dec 2026). Phase 2 is not. The sections below are kept as written so the reasoning behind the decisions stays readable; see "Phasing" for what shipped and what did not.

One thing phase 1 added that was not in the plan: `resources/views/admin/partials/pager.blade.php`. Laravel 9's built-in pagination views are written for Tailwind and there is none on this side, so `->links()` with no argument had been rendering bare unstyled markup on the settlements page all along. With three paginated lists it was worth fixing once rather than living with it three times.

**Revision note (15 Dec 2026).** An earlier draft of this plan proposed a third `admin` role on `users.role`, admin API endpoints behind Sanctum, and a route group inside the Next.js frontend. That is all dropped. The panel is for one person — you — and it is being built as server-rendered Blade pages on the backend host, extending the admin group that already exists in `routes/web.php`. This revision reflects that decision, and it makes the plan much smaller: **no schema change, no new auth mechanism, no API work, and the frontend repo at `C:\frontend` is not touched at all.**

**Decisions taken (15 Dec 2026).** Four questions from the previous revision are now answered, and the plan below reflects all four:

1. **No approval gate.** Gyms keep going live the moment an owner signs up. The panel manages listings after the fact instead of holding them in a queue, and `RegisterService` is not touched.
2. **Turning a gym down sets `status = 'paused'`**, the value that already exists. No new enum value, no schema change.
3. **The host serves the admin domain over HTTPS**, so the panel may carry destructive actions.
4. **The bookings list ships in phase 1**, alongside the gym pages, which pulls the index migration into phase 1 too.

Written against `C:\xampp\htdocs\Gym\gym-website` (Laravel 9) as it stands today. A note on the root `CLAUDE.md` at `C:\xampp\htdocs\CLAUDE.md`: it describes a different Laravel codebase (Reportcard / Gateway V2) and does not apply to GymXpass. Everything below comes from reading this repository's own routes, models, migrations, services and CSS.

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

**Gyms go live immediately, and that stays.** `gyms.status` is `enum('pending', 'active', 'paused')` defaulting to `pending`, and every public read filters on it — `NearbyGymController`, `FeaturedGymController` and `GymController::show` all require `status = 'active'`. But `App\Services\Auth\RegisterService::registerOwner()` hard-codes `'status' => 'active'` when it creates the gym, so the `pending` default never applies to a real signup and nothing is ever held back.

That is now a decision rather than a gap: **no approval gate.** `RegisterService` is not touched, signup stays instant, and the panel's job on gyms is reactive — look at a listing that has already gone live and pause it if it is wrong. The `pending` state therefore has no producer and stays unused; it is left in the enum because removing an enum value would mean another raw `ALTER TABLE` for no benefit.

One loose end this leaves, worth a separate decision: `AuthController::registerOwner` still answers a successful signup with *"Gym registered! We will verify your listing within 24 hours."* With no gate, that sentence promises something that does not happen. It is a one-line copy change in the controller, not part of this plan, but it should not sit there indefinitely.

**What the data model can and cannot support** — see section 3. Short version: gyms, bookings and settlements are fully there; reviews have no moderation state at all; coverage areas are not in the database; there are no aggregate queries for analytics.

---

## 1. Who the admin is

**Decided: nobody new. Keep `AdminBasicAuth` and the shared `.env` credentials. No `admin` role, no admins table, no flag, no migration.**

You are the only operator, the mechanism already exists and already guards real money, and the whole point of building on this side is to not pay for a second identity system. The earlier draft's argument for a third role only made sense when the panel was going to be a Sanctum-authenticated API consumed by the Next app; on the Blade side it buys nothing and costs a schema change to `users.role` and `otp_codes.role`, both of which are MySQL enums needing a raw `ALTER TABLE` because this project has no `doctrine/dbal`.

What this costs, stated plainly so it is a choice and not an accident:

- **No record of who did what.** With one shared credential there is no user id to attach to an action. Fine for one person. The moment a second person needs access, this breaks, and that is the point at which the role-based plan from the earlier draft becomes worth its cost.
- ~~**No logout.**~~ Fixed on 15 Dec 2026: HTTP basic auth was replaced with a session login at `/admin/login`, so there is a Sign out button and the password is sent once instead of on every request. The credentials themselves did not change — still the shared `ADMIN_USERNAME` / `ADMIN_PASSWORD` from `.env`, still no admin row in the users table.
- **The credential is in `.env`,** so it is as safe as the server is. It is not hashed anywhere, because there is nothing to hash it against.

One thing the middleware already gets right: if either env var is missing or empty it denies everything, rather than letting a blank password through. It fails closed. Keep that behaviour when touching the file.

---

## 2. Access control

### The gate

`admin.auth` on the route group, exactly as now, applied to the group and never per route. Every new admin page and every new admin action goes inside that one group. There is no admin URL outside it.

Because this is server-rendered Blade, the middleware *is* the whole boundary — there is no second client-side guard to get confused about, and no token to leak. That is the real simplification of building here instead of in the Next app.

### Three things to fix about the gate while we are here

These are small, and they matter more once the panel can change gym status and mark money paid, not just display things.

**HTTPS is confirmed on the host, so set the cookie flag to match.** The login form posts the password once over TLS, and after that the session cookie is what identifies the browser — so TLS is what keeps both off the wire. (Before 15 Dec 2026 this area used HTTP basic auth, which re-sent the username and password, base64-encoded — encoding, not encryption — on every single request; the session login narrows that exposure to one request.) You have confirmed the host serves this domain over HTTPS, which clears the panel to carry destructive actions. Two things still worth doing, because the application itself does not know that: set `SESSION_SECURE_COOKIE=true` in `.env` so the session cookie is never sent over a plain connection, and consider `URL::forceScheme('https')` in `AppServiceProvider` when the app is in production, since nothing in any provider currently forces it and a generated `route()` link could come out as `http://`.

**There is no brute-force protection.** `routes/web.php` is not in the `api` middleware group, so `throttle:api` never applies to it, and `AdminBasicAuth` has no rate limiting of its own. An attacker can guess the password as fast as the server will answer. Add `throttle:20,1` to the admin group alongside `admin.auth` — twenty requests a minute is generous for one human clicking around and useless for a password guesser.

**Pick a strong password.** With no rate limit today and no account lockout ever, the password is the only thing standing between the internet and a page that can mark payouts paid. A long random string from a password manager, not a memorable one.

None of these three changes anything about how the panel works; they are the cost of the panel being reachable from the internet.

---

## 3. What the panel does, and whether the backend can back it

Honest column: "Data" means the tables and columns already exist. Since this is Blade, a controller reads Eloquent directly — there is no separate API layer to build, so the only question per area is whether the data is there.

| Area | Data exists? | Work needed |
| --- | --- | --- |
| Gym management (pause / reactivate) | **Yes** | Controller + two views + a status action. No schema change, no `RegisterService` change. |
| Payouts | **Yes** | **Already built.** The existing settlements page does this. |
| Bookings oversight | **Yes** | Controller + view, plus one index migration. Phase 1. |
| Users and owners | **Partly** | Listing is easy. There is no suspended or banned state anywhere. |
| Reviews moderation | **No** | `reviews` has no moderation column at all. Needs `hidden_at` plus filtering in two places. |
| Coverage areas / cities | **No** | Not in the database. Hardcoded in two frontend files. |
| Platform analytics | **No** | No aggregate queries exist. |

### Area by area

**Gym management.** Not an approval queue — gyms are already live by the time you see them. This is the page you open when a listing looks wrong: a gym with no photos, a silly monthly rate, an address that does not exist, an owner who has stopped answering. You look at it and either leave it alone or pause it. The public endpoints already honour `status`, so pausing takes the listing out of search, off the featured list, and makes its detail page 404 — immediately, with no deploy.

A controller, two views, and one POST action.

- `GET /admin/gyms` — paginated list with an `?status=active|paused` chip filter, mirroring how the settlements page does its filter, newest first so a fresh signup is at the top. Eager-load the owner (`Gym::with('owner')`) so a 50-row page is two queries, not fifty-one. Showing the photo count per row is what makes a bad listing obvious at a glance, so count it with `withCount('images')` rather than loading every image row.
- `GET /admin/gyms/{gym}` — one gym with everything needed to judge it: owner name and contact, address, coordinates, monthly rate and the derived `pricing`, the photos (`$gym->photoUrls()`), amenities, operating hours.
- `POST /admin/gyms/{gym}/status` — sets `active` or `paused`, `@csrf` protected, redirecting back with a flash callout like the settlements toggle does. Validate against the allowed values rather than passing the request straight into `update()`.

Two notes on the listing query. `gyms` has no index on `status` or `created_at`, so a status-filtered, date-sorted list will scan; `(status, created_at)` goes into the same index migration as the bookings indexes. And `Gym` uses `SoftDeletes`, so the default query already hides deleted gyms — if you ever want to see one, that needs `withTrashed()` explicitly, which phase 1 does not include.

Pausing a gym writes to a live row, so the action asks for confirmation in the page before it posts, and the flash message afterwards names the gym and the new status. There is no bulk action and no "pause all" — one gym at a time, by id.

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

**Platform analytics — out of scope.** No aggregate queries exist, and the owner-facing analytics page in the Next app is still invented figures behind a visible "Sample data" notice. A platform-wide version needs its own query work and its own indexes. Counting gyms by status and summing pending payouts covers what one operator actually needs, and both come free with the pages above.

---

## 4. Where it lives and how it is put together

Everything inside this repository, under the existing admin group.

```
routes/web.php                              — add routes to the existing admin.auth group
app/Http/Controllers/Admin/GymController.php      — new (name it AdminGymController or keep
                                                     the Admin\ namespace; the namespace
                                                     already distinguishes it from the
                                                     public App\Http\Controllers\GymController)
app/Http/Controllers/Admin/BookingController.php  — new
resources/views/admin/layout.blade.php      — new: <head>, shared.css, sidebar, @yield('content')
resources/views/admin/partials/sidebar.blade.php  — new, shaped like partials/gym-sidebar.blade.php
resources/views/admin/gyms/index.blade.php  — new
resources/views/admin/gyms/show.blade.php   — new
resources/views/admin/bookings/index.blade.php     — new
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

### Phase 1 — gyms, bookings, and a shared layout — **built, commit `13420d0`**

Everything you asked for in the first slice. Four pages in the panel: gyms, one gym, bookings, and the settlements page that already existed.

Verified against a throwaway SQLite database, never against live data: all six routes register, every Blade template compiles, the pages answer 401 without credentials and 200 with them, the filters and the booking search filter for real, pausing and reactivating a gym writes the right status while an invalid one is rejected and leaves the row alone, and the three lists run a flat 3, 5 and 6 queries whatever the row count. `EXPLAIN QUERY PLAN` shows each new index being used rather than the table scanned.

**Still to do by hand, outside the code:** set `SESSION_SECURE_COOKIE=true` in the production `.env`, and run the index migration on the server. Neither is something a commit can do.

1. `throttle:20,1` added to the admin route group, and `SESSION_SECURE_COOKIE=true` set (section 2).
2. `resources/views/admin/layout.blade.php` and `admin/partials/sidebar.blade.php`.
3. `resources/views/admin/settlements.blade.php` rewritten to `@extends` the new layout — same output, no duplicated `<head>`.
4. One index migration, before the pages that need it: `(status, created_at)` on `gyms`, `(status, created_at)` on `bookings`, `(payout_status, created_at)` on `settlements`. Index-only, no data touched.
5. `Admin\GymController` with `index`, `show` and `updateStatus`, plus three routes in the existing group.
6. `admin/gyms/index.blade.php` (status chips, owner eager-loaded, photo count) and `admin/gyms/show.blade.php` (full detail, pause / reactivate with a confirm).
7. `Admin\BookingController` with `index`, plus `admin/bookings/index.blade.php` — filters on status, gym and date range, with user, gym and plan eager-loaded.

Order matters: step 4 lands before steps 5 to 7, so no admin page ever runs an unindexed scan against live tables, not even once in testing.

`RegisterService` is not touched in this phase or any other. No approval gate.

### Added after phase 1 — session login, 15 Dec 2026

HTTP basic auth was replaced with a login page, because basic auth has no log out and re-sends the password on every request. Same shared credentials from `.env`, no schema change, no admin role:

- `app/Http/Middleware/AdminAuth.php` replaces `AdminBasicAuth.php` (deleted); the `admin.auth` key in `Http\Kernel` now points at it. It checks one session flag and redirects to the login page, remembering the page that was asked for.
- `app/Http/Controllers/Admin/AuthController.php` checks the credentials with `hash_equals`, regenerates the session id on success so a planted session id cannot become a signed-in one, and fails closed if either `.env` value is missing.
- `resources/views/admin/login.blade.php`, standalone — there is no sidebar to show somebody who is not signed in.
- The login routes sit outside the gated group, or signing in would need a signed-in session. `POST /admin/login` is `throttle:5,1`; the gated pages are `throttle:60,1`.
- Sign out button in the sidebar, posting to `POST /admin/logout`, which invalidates the session and reissues the CSRF token.

Verified locally: a gated page redirects to the login page when signed out, a wrong password gives one generic message without saying which field was wrong, the right password lands on the page originally asked for, the session id changes on login, the sixth login attempt in a minute returns 429, and after signing out the gated pages redirect again.

### Added later — "Log in as owner", 22 Dec 2026

The customer success team needed to open a gym owner's account to see an owner's problem for themselves, with a record of who did it. Built as read-only, 60 minutes, one-time link; see the "Log in as owner" paragraph of the README's Admin Panel section for how it works.

- One table, `admin_impersonations`, no foreign keys (an audit log should outlive what it points at). Only added to and filled in, never deleted from.
- Routes: `POST /admin/gyms/{gym}/impersonate`, `GET /admin/impersonations`, and the public `POST /api/admin/impersonation/exchange`.
- `ImpersonationGuard` runs behind `auth:sanctum` for the whole API group. It does nothing for normal tokens.
- **Known limit:** the "who" is a name typed into a box, because there is still one shared admin password. The day that matters (a dispute about who opened an account), build the per-person login from "Later, or never" below and replace the box with it.
- **Changes allowed (added the same day):** an optional "Allow changes" tick on the button, stored as `admin_impersonations.read_only` (default true, migration `2026_12_22_100000`). View only stays the default. A write visit's individual changes are not logged, only that the visit happened and who opened it; log each write request if that ever matters.

### Phase 2 — only if it is actually hurting

8. `reviews.hidden_at`, filtering in **both** `ReviewController::publicIndex` and `ReviewController::summary`, and an `admin/reviews` page.
9. `admin/users` listing with a role filter and search.

Worth doing when there is a bad review or a bad account you actually need to deal with. Until then it is a page for a problem you do not have.

### Later, or never

Coverage areas as a table with admin CRUD (needs frontend changes too); platform analytics; automated payouts; a real admin identity with a per-person login and an audit trail — that last one is what to build the day a second person needs access, and the earlier draft of this plan is the sketch for it.

---

## 6. Rules this plan holds itself to

- **No database writes without permission.** The only live-data write in the whole plan is a gym's `status`, from an action you click, one gym at a time. The index migration touches indexes, not rows. No backfill, no mass update, no delete is proposed anywhere.
- **Every list is indexed and eager-loaded.** The `gyms`, `bookings` and `settlements` indexes land in step 4, before any of the pages that query them. Every list eager-loads its relations, so a 50-row page is a handful of queries rather than 150.
- **Simple enough to read in one pass.** One middleware with one comparison, one controller per area, one Blade view per page, plain forms. No policies, no gates, no permission system, no base admin controller.
- **No UI over data that does not exist.** Reviews moderation, user suspension, coverage areas and platform analytics are each marked as needing backend work first, rather than drawn as pages that would show invented figures.
- **One design system on this side.** `shared.css` as it stands. The frontend's chartreuse tokens stay in the frontend.

---

## What still needs a word from you

Nothing blocks phase 1 — the four open questions are answered and written into the plan above. Two small things are worth a yes or no at some point, neither of which holds up the build:

1. **The signup message.** `AuthController::registerOwner` still tells a new owner *"Gym registered! We will verify your listing within 24 hours."* With no approval gate, nothing verifies anything. One line to change, in the controller, whenever you want it changed.
2. **Bookings filters.** The plan assumes status, gym and date range are the three filters worth having. If what you actually reach for is a booking reference or a phone number, say so and the page gets a search box instead of a third filter.

And one standing rule for the build itself: the only thing phase 1 writes to live data is a gym's `status`, from the one action you click, one gym at a time. The index migration touches indexes, not rows. Nothing else in this plan updates, deletes or backfills anything.
