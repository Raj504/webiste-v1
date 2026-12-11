# CHARLIE — Payouts page on real data

The owner dashboard's Payouts page used to be a mock: an invented lifetime
figure of ₹31,240, a hardcoded UPI id of `irontemple@paytm`, a fake four-entry
payout timeline and a "sample data" banner. It now reads real money figures
from the `settlements` table through two new read-only API endpoints.

## Files created or changed

Backend (worktree `C:\xampp\htdocs\Gym\gym-website\.claude\worktrees\multiple-agents-2ec97c`):

- **Created** `app/Http/Controllers/Api/PayoutController.php` — the two
  read-only endpoints.
- **Created** `routes/payouts.php` — route definitions, meant to be required
  from inside the existing `auth:sanctum` group in `routes/api.php`.
- **Created** `docs/agents/CHARLIE.md` — this file.

I did not touch `routes/api.php`, `app/Models/Settlement.php`,
`app/Models/Gym.php`, or anything else in the backend. The existing
`Settlement` model is reused as it stands; no second model was written for
that table.

Frontend (`C:\frontend`):

- **Rewritten** `app/dashboard/payouts/page.tsx` — the whole file. It is now a
  client component that fetches both endpoints, and it has a loading state, an
  error state with a "Try again" button, and a real empty state.

No other frontend file was changed. No redux slice was added, the redux store
root was not touched, and no CSS was added or edited — the page reuses classes
that already exist in `app/globals.css` (`payout-hero`, `upi-badge`,
`stat-card`, `data-table`, `pill`, `empty`, `section-head__meta`).

## API contract

Both endpoints are for the authenticated gym owner and return data for that
owner's own gym only. Both are GET, both are read-only, and both sit behind
Sanctum (`auth:sanctum`). Neither takes a request body.

Every response uses the project's standard `ApiResponse` envelope:
`{ "success": bool, "code": string, "message": string, "data": object|null }`.

### GET /api/owner/gym/payouts/summary

Auth: Sanctum bearer token. Request body: none. Query params: none.

Success (200), `code` = `payout_summary_fetched`:

```json
{
  "success": true,
  "code": "payout_summary_fetched",
  "message": "Payout summary fetched.",
  "data": {
    "summary": {
      "lifetime_earnings": 8640,
      "pending_amount": 2840,
      "pending_count": 28,
      "total_commission": 1162,
      "upi_id": "somegym@okhdfcbank"
    }
  }
}
```

- `lifetime_earnings` — sum of `payout_amount` over settlements whose
  `payout_status` is `paid`. Integer rupees. This is money already transferred.
- `pending_amount` — sum of `payout_amount` where `payout_status` is `pending`.
  Integer rupees. Money earned but not transferred yet.
- `pending_count` — how many settlements make up that pending amount.
- `total_commission` — sum of `commission_amount` over **all** of this gym's
  settlements, paid and pending together.
- `upi_id` — read live from `gyms.upi_id`, never from the per-settlement
  snapshot `settlements.gym_upi_id`, and never hardcoded. Can be `null` if the
  owner has not saved one.

Failure (400), `code` = `gym_not_found`, when the authenticated user has no gym
record. This mirrors `Api\Owner\InvoiceController` and
`Api\Owner\BookingController` exactly.

### GET /api/owner/gym/payouts

Auth: Sanctum bearer token. Request body: none.
Query params: `page` (integer, standard Laravel paginator param). Page size is
fixed at 20.

Success (200), `code` = `payouts_fetched`:

```json
{
  "success": true,
  "code": "payouts_fetched",
  "message": "Payouts fetched.",
  "data": {
    "payouts": [
      {
        "id": 412,
        "date": "2026-03-09",
        "booking_ref": "GP-2026-4982",
        "gross_amount": 100,
        "commission_amount": 12,
        "payout_amount": 88,
        "status": "pending",
        "paid_at": null
      }
    ],
    "pagination": {
      "current_page": 1,
      "last_page": 4,
      "per_page": 20,
      "total": 73
    }
  }
}
```

- `date` is the settlement's `created_at` as `Y-m-d`; `paid_at` is `Y-m-d` or
  `null`. Both are machine-readable on purpose — the frontend formats them for
  display. (Note that the rest of the owner API is inconsistent here:
  `InvoiceController` sends `Y-m-d`, `BookingController` sends `d M Y`. I went
  with `Y-m-d`.)
- `status` is the raw enum value, `pending` or `paid`.
- `booking_ref` is `null` only in the theoretical case of a settlement whose
  booking row is gone. The FK cascades on delete so it should never happen, but
  the controller guards for it rather than throwing.
- Newest first, ordered by `created_at` descending then `id` descending so the
  order is stable when two settlements share a timestamp.

Failure (400), `code` = `gym_not_found`, same as above.

### Deliberately not built

There is **no** endpoint that marks a settlement as paid, and the controller
never calls `Settlement::markAsPaid()`. Paying a gym moves real money, so that
stays a human action outside this API. Nothing in this work writes to the
database.

## The line to add to routes/api.php

Inside the existing `Route::middleware('auth:sanctum')->group(function () { ... })`
block — next to the other `owner/gym/...` route groups is the natural spot —
add:

```php
    require __DIR__ . '/payouts.php';
```

`routes/payouts.php` does **not** apply the auth middleware itself, so it must
be required from inside that group. Required anywhere else, these routes would
be public and they return a gym's money. No `use` statement needs adding to
`routes/api.php`; `routes/payouts.php` imports the controller itself.

## SQL shape of each query, and the index it uses

`settlements` has, from `2026_07_22_161328_create_bookings_and_settlements_table.php`,
`foreignId('gym_id')->constrained()` and `foreignId('booking_id')->constrained()`.
MySQL automatically creates an index for a foreign key column, so there is an
index on `settlements.gym_id` (named `settlements_gym_id_foreign`) and one on
`settlements.booking_id`. There is **no** composite index on
`(gym_id, payout_status)` or `(gym_id, created_at)` today.

`summary` runs four aggregate queries. All four are SQL aggregates — no
settlement rows are ever loaded into PHP and summed there.

```sql
-- 1. lifetime_earnings
select sum(payout_amount) from settlements
 where gym_id = ? and payout_status = 'paid';

-- 2. pending_amount
select sum(payout_amount) from settlements
 where gym_id = ? and payout_status = 'pending';

-- 3. pending_count
select count(*) from settlements
 where gym_id = ? and payout_status = 'pending';

-- 4. total_commission
select sum(commission_amount) from settlements
 where gym_id = ?;
```

All four seek on `settlements_gym_id_foreign`, so each one touches only this
gym's rows — never a full table scan. Queries 1, 2 and 3 then filter
`payout_status` on those rows, which is cheap because the row set is already
one gym's history.

`index` runs three queries (the paginator's count, the page itself, and the
eager load):

```sql
select count(*) as aggregate from settlements where gym_id = ?;

select * from settlements
 where gym_id = ?
 order by created_at desc, id desc
 limit 20 offset ?;

select id, booking_ref from bookings where id in (?, ?, ... );
```

The first two use `settlements_gym_id_foreign`. The `order by created_at` is
not covered by an index, so MySQL sorts the matched rows — again only one gym's
rows, so it is a small sort, not a table scan. The third query is the eager
load (`with('booking:id,booking_ref')`): one query for the whole page instead
of one per row, so there is no N+1, and it looks up by primary key.

### Index recommendation (not applied)

If a single gym ever accumulates a very large number of settlements, two
composite indexes would turn the summary sums into index-only reads and remove
the history sort:

```sql
ALTER TABLE settlements ADD INDEX settlements_gym_status_idx (gym_id, payout_status);
ALTER TABLE settlements ADD INDEX settlements_gym_created_idx (gym_id, created_at);
```

I did **not** write a migration for this and did **not** run anything. It is a
suggestion for you to decide on. At current data volumes the existing `gym_id`
index is enough.

## Cross-gym isolation

This is the one thing that cannot be wrong, so here is exactly how it works.
Both methods start with:

```php
$gym = $request->user()->gym;
if (!$gym) { return ApiResponse::badRequest('gym_not_found', 'Gym not found.'); }
```

`User::gym()` is a `hasOne(Gym::class)`, so the gym comes from the Sanctum-
authenticated user and nothing else. Every query then filters
`Settlement::where('gym_id', $gym->id)`. There is no gym id, gym slug or
settlement id taken from the URL, the query string or the body anywhere in this
controller, so there is no parameter an owner could tamper with to read another
gym's money. The `index` route has no `{id}` segment at all.

I chose `Settlement::where('gym_id', $gym->id)` over adding a
`settlements()` relation to `App\Models\Gym` for two reasons: it keeps the
scoping visible on every single query instead of hidden behind a relation name,
and it avoids editing `Gym.php`, which another agent may be in.

## What I verified, and what I could not

Verified:

- `npx next build` in `C:\frontend` passes clean — compiled successfully,
  TypeScript ran, all 18 pages generated, `/dashboard/payouts` included. This
  is the only real type check, as the dev server does not type-check.
- `php -l` passes on both new PHP files (no syntax errors).
- The CSS classes the rewritten page uses all exist in `app/globals.css`
  (checked each one by line number: `payout-hero`, `payout-hero__amount`,
  `payout-hero__kicker`, `payout-hero__note`, `upi-badge`, `upi-badge__id`,
  `upi-badge__status`, `stat-card` and its `--green/--yellow/--blue/--brand`
  icon variants, `data-table`, `pill--green`, `pill--yellow`, `empty`,
  `section-head__meta`).
- The frontend's axios base URL is not hardcoded: the page imports
  `axiosInstance` from `@/utils/axios/axiosClient`, which builds its baseURL
  from `NEXT_PUBLIC_BACKEND_DEV_URL` / `NEXT_PUBLIC_BACKEND_PROD_URL`. That env
  value already ends in `/api`, which is why the page calls
  `/owner/gym/payouts` and not `/api/owner/gym/payouts`. The interceptor in
  that client already attaches the bearer token, so the page adds no auth
  header of its own.
- The controller matches the owner-gym resolution pattern in
  `Api\Owner\InvoiceController` and `Api\Owner\BookingController` — read both
  before writing.
- The `Settlement` model, its casts and its relations were read before use; the
  integer casts mean `gross_amount`, `commission_amount` and `payout_amount`
  come out of the API as JSON numbers, not strings.

Could **not** verify:

- **Nothing on the backend was executed.** This worktree has no `vendor/`
  directory, so I could not boot Laravel, could not run `php artisan route:list`
  or `tinker`, and could not hit either endpoint. I re-read the controller
  carefully instead. Specifically unexercised: the actual JSON that comes back,
  whether `->sum()` returns `"0"` versus `0` on this MySQL/driver combination
  (the controller casts with `(int)` to make that moot), and the paginator's
  `last_page` when there are zero rows (Laravel returns 1, which the frontend
  handles because it branches on `total === 0` rather than on `last_page`).
- **No database was touched at all** — no query was run, no data read, nothing
  written. So I have not seen a single real `settlements` row. I am trusting
  the migration and the model for the column names, types and enum values.
- **The frontend page was never opened in a browser.** `next build` type-checks
  it but does not render it. The loading, error and empty states compile but
  have not been looked at on screen, so the visual balance of the three states
  is unverified — particularly the big hero figure now using
  `var(--text-primary)` on the green-dim hero background.
- Whether the route file is actually wired in. It is not: you add that line.
  Until then the endpoints 404 and the page will show its error state.

## Assumptions I made

- **"Lifetime earnings" means money actually paid out.** I read it as the sum
  of `payout_amount` where `payout_status = 'paid'`, which matches the brief.
  Pending money is reported separately as `pending_amount`. If you would rather
  the lifetime figure mean "everything earned, paid or not", that is a one-line
  change — but I think separating them is the honest reading, since an owner
  should not see unpaid money inside a number labelled as what they have
  received.
- **Commission is reported across all settlements**, paid and pending, not just
  paid ones. The brief said "total commission deducted" without qualifying it,
  and the commission is deducted at booking time regardless of payout state.
  Worth a second look if you meant paid-only.
- **Page size of 20**, fixed. I did not expose a `per_page` parameter, so a
  client cannot ask for a huge page.
- **No status filter** on the history endpoint. The frontend does not need one
  yet, and adding it meant extra validation for no current gain.
- The old page's "Download Statement" and "Edit UPI" buttons are gone. Neither
  had an endpoint behind it, and there is no UPI editor anywhere in the
  frontend (`upi_id` only appears in signup, the dashboard home, an auth action
  and the dashboard slice). A button that does nothing is worse than no button.
- The old page's "Revenue by Plan" and "Commission Breakdown" panels are gone
  too. Both were fully invented, and reproducing them for real needs a
  per-plan aggregate endpoint that is outside this task. Revenue by plan is a
  reasonable follow-up: it would be a `group by gym_plan_id` over bookings
  joined to settlements.
- The animated count-up on the figures is gone. It made sense for invented
  numbers; for real money it just delays the truth and, as the bookings page
  comment notes, stale intervals can overwrite a correct value.

## Open risks

- **Money correctness depends on who writes `settlements` rows.** This page is
  a mirror. If the booking/webhook path ever writes a settlement for a booking
  that was not actually paid, or writes a wrong `payout_amount`, the owner now
  sees that wrong number presented as real money owed. Worth confirming that
  `settlements` rows are only created for `status = 'paid'` bookings — I read
  the Settlement model but did not audit the webhook that creates its rows.
- **Cancelled and refunded bookings.** `bookings.status` has `cancelled` and
  `expired`, but a settlement has no link to that status beyond the FK, and
  nothing in this read path excludes a settlement whose booking was later
  cancelled. If cancellation does not delete or zero the settlement row, a
  cancelled booking's payout would still be counted as pending money owed. I
  did not change any behaviour here; flagging it because it is the most likely
  way these figures could overstate what a gym is owed.
- **Cross-gym leakage** is guarded as described above, and I am confident in it
  on reading — but it has not been exercised against a live server. If you want
  one manual check before trusting this, log in as two owners and confirm each
  only sees their own totals.
- **Rupees-as-integers** is assumed throughout, matching the migration's
  comments. If payouts ever need paise, every figure here is wrong by 100x.
  Nothing in this change makes that harder or easier to fix.
- The hero's pending figure is presented as "transferred to your UPI manually"
  rather than the old page's "auto-transfer ... tomorrow 10 AM", because there
  is no payout automation and no transfer schedule in the codebase. If a
  schedule does exist somewhere I did not find, that line should say so.

## 2026-12-11 — dynamic homepage cards

The homepage's four gym cards were fully invented — "Iron Republic Fitness"
★4.8 ₹299 in Indiranagar, "Tidewater Strength" ₹449, "Salt & Sweat" in Anjuna
with 97 reviews, "Capital Barbell Club" in Hauz Khas with 254 reviews. Names,
ratings, review counts, prices, opening hours, amenities and cities were all
made up, as were the hero's "★ 4.7 avg gym rating", "8 Gyms live", "1,240
Travelers trained" and "1 Cities live". All of it now comes from the database
through one new public endpoint.

### Files changed

Backend (`C:\xampp\htdocs\Gym\gym-website`):

- **Created** `app/Http/Controllers/Api/FeaturedGymController.php` — the public
  endpoint.
- **Created** `routes/featured.php` — temporary route file, see below for where
  it belongs.
- **Changed** `docs/agents/CHARLIE.md` — this section appended; the earlier
  payouts section is untouched.

Frontend (`C:\frontend`):

- **Changed** `app/page.tsx` — added the types, the fetch, the loading/error/
  empty states, a `GymBrandCard` component, and replaced the four hardcoded
  `brand-card` blocks and the hero's hardcoded stats.

Nothing else was touched. I did not open `routes/api.php`, `app/Models/Review.php`,
`ReviewController`, `routes/reviews_v2.php`, `components/GymDetails.tsx`,
`app/search/page.tsx` or any dashboard page. No migration was written and no
schema changed. No CSS was added — the cards reuse the existing `brand-card`
classes and the loading/error/empty states reuse the existing `.empty` class.
No redux slice was added and the store root was not touched; the homepage uses
local `useState`.

### API contract

**GET /api/gyms/featured** — public, no auth, no request body, no query
params. Read-only.

Success (200), `code` = `featured_gyms_fetched`, inside the project's standard
`ApiResponse` envelope. This is the real response from the local database,
copied from the run described further down:

```json
{
  "success": true,
  "code": "featured_gyms_fetched",
  "message": "Featured gyms fetched.",
  "data": {
    "gyms": [
      {
        "id": 4,
        "name": "Raj's Gym",
        "city": "ranibagh",
        "area": "sheetla mandir",
        "cover_photo": null,
        "price": {
          "amount": 100,
          "label": "Day pass",
          "duration": 1,
          "unit": "day",
          "is_day_pass": true
        },
        "today_hours": {
          "day": "Friday",
          "open": "06:00:00",
          "close": "22:00:00",
          "closed": false
        },
        "amenities": [
          { "id": 1, "name": "AC", "icon": "🧊" },
          { "id": 2, "name": "Lockers", "icon": "🔒" },
          { "id": 4, "name": "Parking", "icon": "🅿️" }
        ],
        "average_rating": 4.3,
        "reviews_count": 6
      }
    ],
    "stats": {
      "active_gyms": 4,
      "cities": 4,
      "travelers_trained": 5,
      "reviews_count": 18,
      "average_rating": 4.1
    }
  }
}
```

Field notes:

- At most 4 gyms, all `status = 'active'`, best average rating first, ties
  broken by id. 4 because the homepage grid holds four cards.
- `cover_photo` — the first image in display order, as a URL, or `null` when
  the owner has uploaded none. The card then falls back to its colour block.
- `price` — see the next section. `null` when the gym has no enabled plan.
- `today_hours` — `null` when the owner has set no row for today. The card then
  says "Hours not listed" rather than inventing 6 AM – 10 PM.
- `amenities` — at most three, each `{ id, name, icon }`.
- `average_rating` — rounded to one decimal, or `null` when the gym has no
  reviews. The card shows "New" for `null`, never a score of 0.
- `reviews_count` — integer, 0 allowed.
- `stats.average_rating` — the platform-wide average across all reviews, or
  `null` when there are no reviews at all, in which case the hero drops the
  "avg gym rating" line entirely.
- Deliberately absent: `qr_token` (the check-in secret) and `upi_id`, same rule
  as the public gym detail endpoint. Nothing here returns a gym model raw.

There is no error path other than a 500 — the endpoint takes no input, so there
is nothing to validate and nothing to 404 on. An empty database returns an
empty `gyms` array with zeroed stats, not an error.

### Where the route goes

I did not edit `routes/api.php`. The route lives in `routes/featured.php` for
now, holding exactly one line:

```php
Route::get('/gyms/featured', [FeaturedGymController::class, 'index']);
```

It belongs in the **public** section of `routes/api.php` — the block above
`Route::middleware('auth:sanctum')` that already holds `/gyms/nearby`,
`/gyms/{id}/plans` and `/gyms/{id}`. Put it **before**
`Route::get('/gyms/{id}', ...)`. Today that ordering is not strictly required,
because the `/gyms/{id}` route carries `->whereNumber('id')` and so cannot match
the literal segment "featured" — but if that constraint is ever dropped, a
later registration would be swallowed by the wildcard. ALPHA can inline it and
delete `routes/featured.php`; the controller import to add is
`use App\Http\Controllers\Api\FeaturedGymController;`.

### How I resolved the price problem

I read the real `gym_plans` rows before writing anything, and they are as
uneven as you said:

| gym | enabled plans |
|-----|----------------|
| 4 | 1 Day ₹100, 3 Day ₹250, 7 Day ₹500, 1 Month ₹1000 |
| 1 | 10 Days Pass ₹350 only |
| 3 | Month Pass ₹10000 only |
| 2 | none at all |

The column is `unit`, not `duration_unit`, and the controller uses `unit`
throughout. The rule it implements, in `resolvePrice()`:

1. Among the gym's **enabled** plans, prefer those with `unit = 'day'` and
   `duration = 1`, and take the cheapest. Label: "Day pass".
2. If there is no single-day plan, take the cheapest enabled plan of any
   duration and label it with its real duration — "10-day pass ₹350",
   "1-month pass ₹10,000". The card never implies that buys one day.
3. If the gym has no enabled plan, `price` is `null` and the card prints
   "No pass listed" with no number.

A day rate is never synthesised by dividing a longer pass. The response also
carries `is_day_pass`, `duration` and `unit` so the frontend can word things
carefully without re-deriving the rule. Disabled plans are filtered out in the
eager-load constraint, so a disabled plan's price can never reach a card.

One consequence worth seeing: with real data the homepage now shows ₹100 for
gym 4, "10-day pass ₹350" for gym 1, "1-month pass ₹10,000" for gym 3 and no
price for gym 2. The ₹10,000 figure is honest but startling on a card that used
to say ₹349. If that reads badly in the grid, the fix is for that gym's owner to
add a day pass, not for this endpoint to divide.

### Query shapes and indexes

The list is one query plus one eager-load query per relation, regardless of how
many gyms come back — no N+1 across plans, amenities, hours or photos:

```sql
select gyms.*,
       (select avg(reviews.rating) from reviews
         where reviews.gym_id = gyms.id) as reviews_avg_rating,
       (select count(*) from reviews
         where reviews.gym_id = gyms.id) as reviews_count
  from gyms
 where status = 'active' and gyms.deleted_at is null
 order by reviews_avg_rating desc, id asc
 limit 4;

select * from gym_images   where gym_id in (?, ?, ?, ?) order by sort_order, id;
select * from gym_plans    where gym_id in (?, ?, ?, ?) and is_enabled = 1;
select * from gym_operating_hours where gym_id in (?, ?, ?, ?);
select amenities.*, gym_amenity.gym_id as pivot_gym_id
  from amenities join gym_amenity on amenities.id = gym_amenity.amenity_id
 where gym_amenity.gym_id in (?, ?, ?, ?);
```

(`withAvg`/`withCount` compile to correlated subqueries like the two above.)

Indexes used:

- The four eager loads all filter `gym_id IN (...)`. Every one of those tables
  declares `gym_id` with `foreignId()->constrained()`, and MySQL creates an
  index for a foreign key column, so each is an index range scan, not a table
  scan. The pivot `gym_amenity` likewise has an index on `gym_id`.
- `reviews.gym_id` is a foreign key too, so both review subqueries seek on
  `reviews_gym_id_foreign` — one indexed lookup per returned gym, which with
  `LIMIT 4` is four lookups.
- `gyms.status` has **no** index. The gyms table is small (4 rows locally, and
  it only ever holds partner gyms) so this is a tiny scan today, and the
  `LIMIT 4` caps the review subqueries regardless. If the gyms table ever grows
  into the thousands, `ALTER TABLE gyms ADD INDEX gyms_status_idx (status);`
  would be worth adding — plus noting that `ORDER BY reviews_avg_rating` is a
  computed column and therefore always a sort, which no index can remove.
  **I did not write that migration and ran nothing.**

The hero stats are four more SQL aggregates, no rows loaded into PHP:

```sql
select count(*) from gyms where status = 'active' and deleted_at is null;
select count(distinct LOWER(city)) from gyms where status = 'active' and deleted_at is null;
select count(distinct user_id) from bookings where status = 'paid';
select count(*) from reviews;
select avg(rating) from reviews;
```

`count(distinct LOWER(city))` cannot use an index — it is a function on the
column — but again the gyms table is tiny. `bookings.status` is an enum with no
index; that one is the only stat query that will grow with usage, and it is a
candidate for `(status, user_id)` if the bookings table gets large. Cities are
lowercased before counting because owners type them by hand and the live data
already mixes "Rishikesh" with "dehradun".

### What I verified, and what I could not

Verified:

- **The endpoint's real output.** I instantiated the controller in
  `php artisan tinker --execute` and printed `index()->getContent()` against the
  local MySQL. Every SELECT, no writes — nothing in this controller can write.
  The JSON above is that actual output. It confirms the three awkward cases:
  gym 4 gets "Day pass ₹100", gym 1 gets "10-day pass ₹350", gym 3 gets
  "1-month pass ₹10,000", and gym 2 comes back with `price: null`.
- **The real data, before coding.** I read `gyms` (4 active), `gym_plans` (6
  rows, the spread in the table above), `reviews` (18 rows, per-gym averages
  3.75 / 4.25 / 3.75 / 4.33), `gym_amenity` (only gym 4 has any),
  `gym_images` (**empty** — no gym has a photo locally), and
  `gym_operating_hours`.
- **The `day` column format.** It stores full capitalised English day names
  ("Monday"). I checked rather than assumed, and the match is case-insensitive
  against `now()->format('l')`. I also saw that gym 1 has rows for Monday and
  Sunday only, which is why a missing row for today is handled as `null` rather
  than treated as impossible.
- `php -l` clean on both new PHP files.
- `npx next build` in `C:\frontend` passes — compiled successfully, TypeScript
  ran, all 18 pages generated, `/` included.
- The frontend's base URL is not hardcoded: `app/page.tsx` imports
  `axiosInstance` from `@/utils/axios/axiosClient`, which reads
  `NEXT_PUBLIC_BACKEND_DEV_URL` / `NEXT_PUBLIC_BACKEND_PROD_URL`. That value
  already ends in `/api`, which is why the page calls `/gyms/featured`.
- Every CSS class the new card uses already exists in `app/globals.css`:
  `brand-card`, the `--iron/--cobalt/--cream/--ink` variants,
  `brand-card__hero/__badge/__badge--onink/__rating/__brand/__brand--onink/__body/__name/__meta/__tags/__tag/__price/__price-label/__cta`,
  and `.empty` for the three states.

Could **not** verify:

- **The endpoint over HTTP.** `routes/featured.php` is not wired into
  `routes/api.php` — you asked me not to touch that file — so there is no live
  URL yet. I exercised the controller directly instead. Until ALPHA inlines the
  route, the homepage will show its error state.
- **The page in a browser.** `next build` type-checks but does not render.
  Nobody has looked at the new cards, the loading state, the error state or the
  empty state on screen. Two specific unknowns: how a ₹10,000 price and a
  "No pass listed" card sit in the grid next to a ₹100 one, and the cover-photo
  hero, which **has never been seen at all** because no gym in the local
  database has an image. If a photo looks wrong behind the badge and rating
  pill, that is the code path to look at first.
- **Anything against the deployed backend.** Local MySQL only. I wrote nothing
  to any database.
- Whether BRAVO's reviews work changes the shape of `reviews` in a way that
  affects `withAvg`. I read `app/Models/Review.php` and used it unmodified, but
  BRAVO is editing in the same window, so if the reviews table gains a soft
  delete or a moderation flag, the averages here would need the same filter.

### Assumptions

- **"A handful" means 4**, because the grid has four slots. It is a single
  constant (`FeaturedGymController::LIMIT`) if you want 6 or 8.
- **Order is best-rated first**, ties by id, with unreviewed gyms last (MySQL
  puts NULL last on a `DESC` sort, so that falls out for free rather than
  needing a trick). "Featured" could reasonably mean newest, or hand-picked by
  an admin flag; there is no such flag in the schema, so rating was the only
  honest ranking available.
- **A gym with no reviews shows "New"**, not "★ 0". That felt like the only
  non-lying option that still fills the badge's slot in the layout.
- **I replaced "Travelers trained" and "Cities live" too**, which you did not
  explicitly ask for. They sat in the same stat strip as "Gyms live": leaving
  1,240 and 1 hardcoded beside a live count is exactly the failure your rule
  describes. Travelers trained is now `count(distinct user_id)` over paid
  bookings and **the real number is 5**, down from the invented 1,240. Cities
  live is 4, up from 1. If 5 is too stark for a marketing hero, the honest fix
  is to drop that stat, not to restore the fiction — but it is your call, and
  removing it is a few lines in `app/page.tsx` and one field in the controller.
- The whole hero stat strip and the "avg gym rating" chip are **hidden while
  loading and hidden on error**, rather than animating up to a placeholder.
  That means a visible pop-in on first paint. I preferred a late-appearing true
  number to an instant false one.
- Cards link to `/search/{id}` (the existing gym detail route) instead of the
  old `/search?city=bengaluru` filters, since they now point at specific real
  gyms.
- `today_hours` uses the app's configured timezone via `now()`. Every gym is in
  India so there is no per-gym timezone problem today, but a gym abroad would
  show the wrong day.

### Deliberately left out / still fiction

- **The city ticker** (`Chennai · Udaipur · Manali · Kolkata · Ahmedabad ·
  Bengaluru · Mumbai · Goa · Delhi · Pune`) is still a hardcoded list, and the
  real active gyms are in Rishikesh, Dehradun, Haldwani and Ranibagh — not one
  of those ten cities. It is `aria-hidden` decoration and out of the scope you
  gave me, but it is the loudest remaining untruth on the page, and it sits two
  sections above a now-real "4 Cities live". Worth a follow-up.
- No admin "featured" flag, no pagination, no "view all" beyond the existing
  link to `/search`.
- The endpoint is uncached. It is five cheap queries; if the homepage gets real
  traffic, a short `Cache::remember` around the whole payload would be the
  obvious next step, but caching money-adjacent figures needs a deliberate TTL
  decision, so I left it out.

### Open risks

- **A stale price is the one that matters.** The card shows a real plan price,
  but if an owner changes a plan the homepage reflects it only on the next
  request (fine today, since nothing is cached — this becomes a real risk the
  moment caching is added). Worse in principle: nothing checks that the plan a
  card advertises is the plan the booking flow will actually charge. The card
  shows the cheapest enabled plan; the booking page lets the traveller pick.
  Those are consistent today but they are two separate code paths reading the
  same table.
- **Rating is uncapped by review volume.** A gym with one five-star review
  outranks a gym with twenty four-star reviews. With 18 reviews across 4 gyms
  that is harmless; at scale a minimum-review threshold would be fairer.
- **Cross-gym data exposure**: none that I can see. The endpoint is public by
  design and returns only what a card prints — no owner phone, no `upi_id`, no
  `qr_token`, no `user_id`. I checked that list deliberately because the public
  gym detail endpoint has the same obligation.
- **The frontend has no fallback by design.** If the endpoint 500s the section
  shows an error and the hero stats vanish. That is louder than the old page,
  which always looked fine because it was always lying. It is the correct
  trade-off but it does mean a backend outage is now visible on the homepage.
- `app/page.tsx` is a client component that fetches on mount, so the gym cards
  are not in the server-rendered HTML. No SEO value was lost (the old cards were
  fake gyms) but if these cards are ever meant to be indexed, this needs to
  become a server component or an ISR fetch.
