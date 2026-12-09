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
