# gymXpass platform admin panel — implementation plan

Status: **proposal, not built.** Nothing in this document has been implemented. It is here to be read and approved (or argued with) before any application code is written.

Written against the two repositories as they stand today:

- Backend: `C:\xampp\htdocs\Gym\gym-website` (Laravel 9 API, this worktree)
- Frontend: `C:\frontend` (Next.js 16 / React 19, App Router, branch `master`)

A note on the root `CLAUDE.md` at `C:\xampp\htdocs\CLAUDE.md`: it describes a different Laravel codebase (Reportcard / Gateway V2) and does not apply to gymXpass. Everything below comes from reading this repository's own routes, models, migrations and services.

---

## 0. What exists today, before we add anything

This matters because several assumptions people have about the current system turn out to be wrong, and the plan depends on the real state.

**There are two user roles, and both are an enum.** `users.role` is `enum('traveler', 'owner')`, set in the original `create_users_table` migration. `otp_codes.role` is the same enum. `App\Models\User` exposes `isTraveler()` and `isOwner()`, and the auth form requests validate `role` as `in:traveler,owner`.

**There is already an admin area, and it is not part of the API.** `routes/web.php` registers a basic-auth-gated page:

```php
Route::middleware('admin.auth')->prefix('admin')->group(function () {
    Route::get('/settlements', [SettlementController::class, 'index']);
    Route::post('/settlements/{settlement}/toggle-paid', [SettlementController::class, 'togglePaid']);
});
```

It is a Blade view (`resources/views/admin/settlements.blade.php`, 105 lines) behind `App\Http\Middleware\AdminBasicAuth`, which compares a single shared username and password from `.env` (`ADMIN_USERNAME` / `ADMIN_PASSWORD`). Its own comment says the reason: "there's no admin role in the app". So the need for an operator surface is already proven, and one slice of it already works. This plan replaces that page eventually, but it does not break it on day one.

**Gym approval does not actually exist.** `gyms.status` is `enum('pending', 'active', 'paused')` defaulting to `pending`, and every public read filters on it — `NearbyGymController`, `FeaturedGymController` and `GymController::show` all require `status = 'active'`. The machinery for an approval gate is therefore already in place. But `App\Services\Auth\RegisterService::registerOwner()` hard-codes `'status' => 'active'` when creating the gym, while the API response it returns says *"Gym registered! We will verify your listing within 24 hours."* Nobody verifies anything. Every gym that signs up is live on the marketplace immediately. This is the single strongest argument for building the panel, and it is also the one change that must not ship before an admin exists to work the queue.

**Owner routes are not gated by role.** Nothing checks `isOwner()` on the way into the `owner/gym/*` routes. They work because each controller resolves the gym from the signed-in user (`$user->gym`), so a traveller hitting them simply has no gym. That is adequate today, and it means an admin account — which also has no gym — fails those routes harmlessly without extra work.

**Email OTP is real; SMS is not.** `App\Services\Auth\OtpService` has two channels. The phone channel only writes the code to the log, because no SMS provider has been bought. The email channel sends over the same SMTP as invoices and works. Owners already sign in by email OTP (`POST /api/auth/owner/login/send-otp`, `POST /api/auth/owner/login`). This decides how an admin signs in.

**Email uniqueness is already scoped by role.** Migration `2026_12_14_000000_add_email_identity_for_owners` replaced the global unique index on `users.email` with a unique index on `(email, role)`, because the same person may hold a traveller account and an owner account. The schema already expects one email across several roles.

**Which frontend pages are real.** Worth correcting an older note: `app/dashboard/payouts/page.tsx` and `app/dashboard/reviews/page.tsx` now call real endpoints (`/owner/gym/payouts`, `/owner/gym/payouts/summary`, `/owner/gym/reviews`, `/owner/gym/reviews/summary`) and both carry comments saying an owner must never be shown invented money. Only `app/dashboard/analytics/page.tsx` is still sample data — hardcoded arrays behind a visible "Sample data" notice. Nothing in this plan should be built on top of analytics.

**Coverage areas are not in the database.** `COVERAGE_AREAS` is a hardcoded array in `store/actions/gymAction.ts`, duplicated again in `app/sitemap.ts`. The `/gyms/nearby` endpoint caps its radius, so the frontend merges several hardcoded pockets to cover a city. There is no cities table, no endpoint, nothing an admin could edit.

---

## 1. Who the admin is

**Recommendation: add a third value, `admin`, to the existing `users.role` enum. No separate table, no boolean flag. Admin accounts are created only by an artisan command, never by self-signup.**

### Why a third role

- **The schema already expects multiple roles per email.** The unique index is on `(email, role)`. An admin account can use an email address that already belongs to an owner or a traveller account without colliding. That was a deliberate decision made three weeks ago and it pays off here for free.
- **The login path already exists and really sends mail.** Admins sign in by email OTP, reusing `OtpService`'s email channel. A separate admin users table would need its own guard, its own token provider, its own OTP storage and its own login controller — a second copy of auth, for a handful of staff accounts.
- **`role` is already the discriminator everywhere.** `isOwner()`, `isTraveler()`, the `in:traveler,owner` validation rules, the `role:owner` Sanctum token ability, the `gx_session` cookie on the frontend. A third value slots into all of it. A boolean `is_admin` column would create a user who is *also* an owner, and every owner controller that assumes `$user->gym` exists would then need to think about whether the caller is wearing the owner hat or the admin hat. A role keeps the two apart.
- **Sanctum abilities give a second, cheap check.** `RegisterService` already issues owner tokens as `$user->createToken('mobile', ['role:owner'])`. Admin tokens get `['role:admin']`, so a leaked owner token can never be replayed against an admin endpoint even if the role check were somehow bypassed.

### Why not a separate `admins` table

The usual reason to separate is that staff accounts need different columns (permissions, departments, audit trails) and must never be confused with customers. We have neither need: there is one operator today, and the panel's actions are few. If gymXpass later grows real staff with scoped permissions, a separate table (or a `permissions` JSON column on the admin user) is a clean later migration. Starting there now is building for a team that does not exist.

### Why not a boolean flag

Covered above: it creates dual-hatted users, and the whole codebase is already keyed on `role`.

### The migration, and its one sharp edge

`users.role` and `otp_codes.role` are both MySQL enums. This project does not install `doctrine/dbal`, so Laravel 9 cannot run `->change()`. Changing them needs a raw `ALTER TABLE`, exactly as migration `2026_12_14_000000_add_email_identity_for_owners` already does for `users.phone`:

```sql
ALTER TABLE users      MODIFY role VARCHAR(20) NOT NULL;
ALTER TABLE otp_codes  MODIFY role VARCHAR(20) NOT NULL;
```

I recommend converting both to `VARCHAR(20)` rather than extending the enum to `enum('traveler','owner','admin')`. Reasons: the allowed values then live in one obvious place in PHP (a constant on `User` plus the form-request rules) instead of being split between a migration and a validator; and we never have to run another `ALTER TABLE` the next time a role is added. The cost is that the database no longer rejects a typo — acceptable, since every write path already goes through a validated form request or the seeding command.

Sharp edge to verify before writing it: the statement is MySQL-specific and must be skipped on other drivers, same as the precedent. Laravel renders an enum on SQLite as a `varchar` with a `check` constraint listing the allowed values, so a throwaway local SQLite database built from the original create-table migrations would still reject `role = 'admin'`. `phpunit.xml` has its SQLite lines commented out and there are no real tests yet, so this only bites the local SQLite verification trick. Check it at the time; if it bites, the SQLite branch rebuilds the two tables.

### Creating an admin

A console command, `php artisan admin:create {email} {name}`, which creates the user with `role = 'admin'` and prints the result. No web signup, no API endpoint, no self-service. The public register and login form requests keep `in:traveler,owner` so `admin` can never arrive from outside. This is worth stating plainly in a comment on those rules, because the obvious "tidy-up" a year from now is to widen them to include every role.

---

## 2. Auth and access control

### How an admin signs in

Reuse the owner email-OTP flow, under its own routes so the role is never inferred from a request body:

- `POST /api/auth/admin/login/send-otp` — body `{ email }`, throttled `throttle:5,1` like the owner route, on top of `OtpService`'s own per-address cap of 5 sends an hour.
- `POST /api/auth/admin/login` — body `{ email, otp }`, returns a Sanctum token with the ability `role:admin`.

No admin registration endpoint exists, by design (see above). If the email does not belong to an `admin` user, the send-OTP route returns the same generic answer it would for a wrong address — no "no such admin" tell.

### How admin endpoints are gated — server side, every one

A new route middleware, `admin` → `App\Http\Middleware\EnsureAdmin`, registered in `Http\Kernel::$routeMiddleware`. It reads the authenticated user and returns 403 unless `role === 'admin'`. It is applied to the whole group, not per route:

```php
Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->group(function () {
    // every admin endpoint lives in here
});
```

Two layers, both server-side: `auth:sanctum` proves who you are, `EnsureAdmin` proves what you are. Controllers in the group may then assume an admin and need no per-action check. Where an action is destructive (changing a gym's status, marking money paid), the controller still validates its own input and the route still names the exact resource — no bulk endpoints in phase 1.

### How the frontend gates it, and why that is not the gate

`C:\frontend\middleware.ts` gets `/admin` added to its prefix list, matching on the `gx_session` cookie value `admin`.

**This is routing, not security, and it must never be the only gate.** The file says so itself in its own header comment: the cookie carries no token, proves nothing, and anyone can set it by hand from the browser console. Its entire job is to stop a logged-out visitor landing on an empty shell. The real boundary is the Bearer token on each request plus `auth:sanctum` and `EnsureAdmin` on the Laravel side. Concretely, this means:

- Every admin endpoint carries `['auth:sanctum', 'admin']`. There is no admin endpoint that is "fine to leave open because the UI hides it".
- No admin data is ever embedded in a server-rendered page that the middleware alone protects.
- A reviewer should be able to delete `middleware.ts` entirely and have no data leak — only an uglier experience.

One more frontend-side point: the panel is not linked from anywhere public, and `/admin` should be disallowed in `robots.txt` / the `robots` export. That is tidiness, not protection.

### Two things the frontend needs besides the cookie

- `utils/session.ts` currently types `SessionRole` as `"traveler" | "owner"`. It gains `"admin"`.
- `middleware.ts` currently sends any signed-in non-owner away from `/dashboard` to `/search`. An admin hitting `/dashboard` should go to `/admin`, not `/search`, and an owner hitting `/admin` should go to `/dashboard`. Both are three lines in the existing `startsWithAny` structure.

---

## 3. What the admin panel does, and whether the backend can back it

Honest column: "Data" means the tables and columns already exist; "API" means an endpoint an admin could actually call.

| Area | Data | API | What has to be built |
| --- | --- | --- | --- |
| Gym approval / verification | **Yes** | **No** | `gyms.status` exists and all public reads already filter on `active`. Needs admin list + status-change endpoints, and the `RegisterService` default changed from `active` to `pending`. |
| Bookings oversight | **Yes** | **No** (owner- and traveller-scoped only) | `bookings` holds ref, dates, amount, status, Razorpay ids. Needs a cross-gym admin list with filters, plus an index. |
| Payouts | **Yes** | **Partly** (Blade page, not API) | `settlements` holds the full money breakdown, the UPI snapshot, `payout_status`, `paid_at` and a `markAsPaid()` method. Needs an API wrapper around what the Blade page already does, plus an index. |
| Users and owners | **Partly** | **No** | `users` exists with role and soft deletes. There is no suspended / banned state at all. |
| Reviews moderation | **No** | **No** | `reviews` has no moderation state — no hidden, flagged or removed column, and no reporting mechanism. Deleting the row is the only possible action today. |
| Coverage areas / cities | **No** | **No** | Hardcoded array in two frontend files. Needs a table, a public read endpoint, admin CRUD, and both frontend files changed to fetch it. |
| Platform analytics | **No** | **No** | No aggregate queries exist. The owner analytics page is still sample data. Do not build on it. |

### Area by area

**Gym approval.** The cheapest high-value thing in the whole plan, because the data model is already shaped for it and the public endpoints already honour it. Work: `GET /api/admin/gyms?status=pending|active|paused` (paginated, with owner name and contact eager-loaded to avoid N+1), `GET /api/admin/gyms/{id}`, `POST /api/admin/gyms/{id}/status` taking one of the three values. Then flip `RegisterService` to create gyms as `pending`.

That flip is a real product change and needs your explicit sign-off: from the moment it lands, a gym that signs up is invisible on the marketplace until somebody approves it. It must not ship before the queue is workable, and existing gyms must not be touched — no backfill, no mass status change, nothing written to live rows without your say-so.

Optional, and I would skip it in phase 1: a `verified_at` timestamp and a `status_note` for why something was rejected. Nice for a support conversation, not needed to unblock anything.

**Bookings oversight.** All the data is there. `GET /api/admin/bookings` with filters on status, gym and date range, eager-loading user, gym and plan. One caveat for the scale rule: `bookings` indexes `razorpay_order_id` and `razorpay_payment_id`, and the foreign keys get indexes, but `status` and `created_at` do not. A filtered, date-sorted admin list over a large table would scan. Add a composite index — `(status, created_at)`, and `(gym_id, created_at)` if the per-gym view gets built — in the same migration, before the endpoint ships.

**Payouts.** This is the most finished part of the system: the breakdown, the commission percentage at time of booking, the UPI snapshot, the paid flag and timestamp are all there, and the Blade page already lists and toggles them. The API version is `GET /api/admin/settlements?payout_status=` plus `POST /api/admin/settlements/{id}/mark-paid`. Same index caveat: `payout_status` and `created_at` are unindexed, and the existing page already does `COUNT` and `SUM` over `payout_status = 'pending'` on every load, so an index on `(payout_status, created_at)` is overdue regardless of this plan.

Deliberate non-goal, inherited from the owner-facing routes' own comment: there is no endpoint that *moves* money. Marking a settlement paid records that a human sent a UPI transfer. Automated payouts stay out of scope.

**Users and owners.** Listing and searching users is easy (`GET /api/admin/users?role=&q=`, indexed on what it filters). What does not exist is any notion of suspension. `users` has soft deletes, so "remove this account" is possible, but soft-deleting an owner is crude — their gym rows stay, their bookings stay, and nothing in the app treats a soft-deleted user specially. A proper suspended state needs a new column (`suspended_at`) plus every auth path checking it. I would not build account suspension in the first slices; pausing a gym (`status = 'paused'`) already achieves the thing you would most often actually want, which is taking a bad listing off the marketplace without destroying anything.

**Reviews moderation.** Flagging honestly: **this cannot be built as moderation today.** The `reviews` table has `rating`, `comment`, `owner_reply`, `replied_at` and nothing else. There is no hidden flag, no reported-by, no moderation log. Hiding a review means a new column (`hidden_at` is enough) and then changing both `ReviewController::publicIndex` and `ReviewController::summary` to exclude hidden rows — otherwise a hidden review still moves the public star average, which is worse than not hiding it. That is a small, contained piece of backend work, but it is backend work, and no admin UI should be drawn for it before the column and the filtering exist.

**Coverage areas / cities.** The most expensive item for the least urgent payoff. Today a new city means editing a hardcoded array in `store/actions/gymAction.ts`, remembering to edit the matching list in `app/sitemap.ts`, and redeploying the frontend — if you forget, that city's gyms never appear in search. Making it admin-editable needs a `coverage_areas` table (city, area label, lat, lng, radius, active), a public read endpoint, admin CRUD, and both frontend files rewritten to fetch instead of hardcode, including whatever caching keeps the search page fast. Real work, several days, and it buys you something you currently do a few times a year. Phase 3 at the earliest, and only when adding cities starts to hurt.

**Platform analytics.** Explicitly out of scope. There are no aggregate queries, the owner-facing analytics page is still invented figures behind a warning banner, and a platform-wide version would need its own query work and its own indexes. Counting rows in the approval queue and summing pending payouts covers what an operator actually needs on day one, and both of those come free with the pages above.

---

## 4. Where the panel lives

**Recommendation: a route group inside the existing frontend, at `C:\frontend\app\admin\**`, with its own layout and sidebar. Not a separate application.**

What it reuses as-is, with no new design system:

- `app/globals.css` and its tokens — `--brand`, `--brand-ink`, `--brand-link`, `--bg`, `--surface-1`, `--border-1`, `--text-primary`, `--text-secondary`, the `--r-*` radii, `--t-fast`. No new tokens, no new colours. The contrast rule holds: brand-coloured text on the light background uses `--brand-link`, never `--brand`, and money is `--text-primary`.
- The existing `dash-*` and `sidebar__*` CSS classes, which already cover a sidebar shell, a topbar with title and subtitle, cards and tables.
- `components/icons/Icon`, `components/Wordmark`, `utils/axios/axiosClient` (token interceptor included), `components/PersistBoundary`, and the redux store conventions in `store/slices` and `store/actions`.

What it does not reuse directly: `components/dashboard/DashboardSidebar.tsx`. It is owner-specific — it reads `state.gym`, shows the gym name and a "Partner" badge, and its logout copy says "You'll need your mobile number and an OTP". Copy its structure into `components/admin/AdminSidebar.tsx` with admin nav items and admin copy, keeping the same class names. Trying to make one component serve both roles with conditionals would be the over-abstraction the house style rules out.

Why not a separate app: a second Next project means a second copy of `globals.css` that drifts from this one within a month, a second axios setup, a second deploy, a second build to keep green. The admin panel has maybe a dozen screens and shares every primitive with the owner CRM.

The one honest objection to co-locating is that the admin routes live in the same application as the public marketplace. That is a URL-shape concern, not an access concern: the App Router code-splits per route so public visitors never download admin code, the panel is linked from nowhere, and — the part that actually matters — every byte of admin data comes from an endpoint behind `auth:sanctum` and `EnsureAdmin`.

Layout sketch, mirroring `app/dashboard`:

```
app/admin/layout.tsx          — PersistBoundary + AdminSidebar, same shell as the owner layout
app/admin/page.tsx            — the queue: gyms awaiting approval
app/admin/gyms/page.tsx       — all gyms, filterable by status
app/admin/gyms/[id]/page.tsx  — one gym, with the approve / pause / activate action
app/admin/bookings/page.tsx   — phase 2
app/admin/settlements/page.tsx— phase 2
components/admin/AdminSidebar.tsx
```

---

## 5. Phasing

### Phase 1 — an admin who can approve gyms

The smallest thing that is genuinely useful. It closes the gap where every gym that signs up goes live unchecked.

Backend:

1. Migration converting `users.role` and `otp_codes.role` to `VARCHAR(20)` (raw `ALTER TABLE` on MySQL, skipped on other drivers), with the allowed values moved to a constant on `User`.
2. `User::isAdmin()`, and a comment on the register/login form requests saying why they stay `in:traveler,owner`.
3. `php artisan admin:create {email} {name}`.
4. `App\Http\Middleware\EnsureAdmin` plus the `admin` entry in `Http\Kernel::$routeMiddleware`.
5. `POST /api/auth/admin/login/send-otp` and `POST /api/auth/admin/login`, reusing the owner email-OTP path, token ability `role:admin`.
6. `GET /api/admin/gyms?status=`, `GET /api/admin/gyms/{id}`, `POST /api/admin/gyms/{id}/status` — all inside the `['auth:sanctum', 'admin']` group, with owner eager-loaded.
7. **Separately, and only with your explicit approval:** change `RegisterService::registerOwner()` to create gyms as `pending`. No backfill and no change to existing gym rows.

Frontend:

8. `app/admin/layout.tsx`, `components/admin/AdminSidebar.tsx`.
9. `app/admin/page.tsx` — pending gyms, with approve and reject actions.
10. `app/admin/gyms/page.tsx` and `app/admin/gyms/[id]/page.tsx`.
11. An admin login route, and `"admin"` added to `SessionRole` and to `middleware.ts`.

What phase 1 deliberately leaves alone: the existing basic-auth Blade settlements page keeps running, untouched. It is the only way to mark payouts paid until phase 2 replaces it.

### Phase 2 — money and bookings oversight

Backend: the index migration for `bookings` and `settlements`; `GET /api/admin/bookings` with filters; `GET /api/admin/settlements` and `POST /api/admin/settlements/{id}/mark-paid`.

Frontend: `app/admin/bookings/page.tsx` and `app/admin/settlements/page.tsx`.

Ends with deleting `routes/web.php`'s admin group, `Admin\SettlementController`, `AdminBasicAuth`, `config/admin.php` and `resources/views/admin/settlements.blade.php` in one commit — once, and only once, the new page does the same job. Two admin surfaces with two different auth mechanisms is worse than either alone.

### Phase 3 — moderation and user management, if they are actually hurting

Backend: `reviews.hidden_at` plus filtering in `publicIndex` **and** `summary`; `GET /api/admin/users`; optionally `users.suspended_at` with checks on every auth path.

Frontend: `app/admin/reviews/page.tsx`, `app/admin/users/page.tsx`.

Worth doing only when there is a bad review or a bad account you actually need to deal with. Until then it is UI over a problem you do not have.

### Later, or never

Coverage areas as a table with admin CRUD; platform analytics; automated payouts. Each is real work with a thin payoff at current volume.

---

## 6. Rules this plan holds itself to

- **No database writes without permission.** Nothing here runs an update or a delete against live data on its own. The one product change that alters behaviour for real gyms — making new signups `pending` — is called out separately and waits for an explicit yes. No backfill of existing rows is proposed anywhere.
- **Every admin list is indexed.** `bookings` and `settlements` both need composite indexes before their admin lists ship; that migration is part of phase 2, not an afterthought. Every list eager-loads its relations so a 50-row page is a handful of queries, not 150.
- **Simple enough to read in one pass.** One middleware with one comparison. One controller per area. No policy classes, no gates, no permission system, no abstract base admin controller.
- **Server-side enforcement, always.** `middleware.ts` is routing. `auth:sanctum` plus `EnsureAdmin` is the gate, on every endpoint, with no exceptions.
- **No UI over data that does not exist.** Reviews moderation, user suspension, coverage areas and platform analytics are each marked as needing backend work first, rather than drawn as screens that would show invented figures.

---

## Open questions for you

1. **Approval gate:** do you want new gyms to land as `pending` and stay invisible until approved? That is the point of phase 1, but it changes signup behaviour for real gyms and should not land before the queue works.
2. **Reject vs pause:** when you turn down a gym, should its status become `paused` (reusable, and it already exists) or should we add a distinct `rejected` value? `paused` keeps phase 1 free of schema work.
3. **How many admins:** one account for you, or a few for staff? One account keeps the plan as written; several would make an audit trail of who approved what worth considering sooner.
4. **Phase 1 or phase 2 for payouts:** the Blade page works, so payouts can wait. But if marking transfers paid is the thing you touch most often, it is a small lift to bring it forward and delete the Blade page sooner.
