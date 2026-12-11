# ALPHA — review of Bravo's and Charlie's work, and the route merge

I am the reviewer on this crew. Bravo made the owner dashboard Reviews page read real data,
Charlie made the Payouts page read real settlement data, and both wrote their routes into
separate files so they would not collide while working in parallel. My job was to collapse those
into one route file, check their code against what they claimed, fix what was broken, and write
down what is left.

Nothing in this document was verified by running the backend. This worktree has no `vendor/`
directory, so no `php artisan` command was run, no database was touched, and not one endpoint has
ever been called. Everything below is from reading the code and the migrations.

---

## 1. The route merge

The user wanted exactly one route file. `routes/reviews.php` and `routes/payouts.php` are now
inlined into `routes/api.php`, inside the existing `Route::middleware('auth:sanctum')->group(...)`
block, following the style already in the file. Both separate files are deleted, and there is no
`require` left behind.

### Before — what the two files held

From `routes/reviews.php`:

| Method | URI | Controller | Action | Constraint |
| --- | --- | --- | --- | --- |
| GET | `owner/gym/reviews/summary` | `Api\ReviewController` | `summary` | — |
| GET | `owner/gym/reviews` | `Api\ReviewController` | `index` | — |
| POST | `owner/gym/reviews/{reviewId}/reply` | `Api\ReviewController` | `reply` | `whereNumber('reviewId')` |
| POST | `reviews` | `Api\ReviewController` | `store` | — |

From `routes/payouts.php`:

| Method | URI | Controller | Action | Constraint |
| --- | --- | --- | --- | --- |
| GET | `owner/gym/payouts/summary` | `Api\PayoutController` | `summary` | — |
| GET | `owner/gym/payouts` | `Api\PayoutController` | `index` | — |

Six routes. Neither file applied middleware of its own; both were written to inherit
`auth:sanctum` from the group they were required into.

### After — where each one now lives in `routes/api.php`

| Method | URI | Controller | Action | Constraint | Line | Middleware |
| --- | --- | --- | --- | --- | --- | --- |
| GET | `owner/gym/payouts/summary` | `Api\PayoutController` | `summary` | — | 116 | `auth:sanctum` (group) |
| GET | `owner/gym/payouts` | `Api\PayoutController` | `index` | — | 117 | `auth:sanctum` (group) |
| GET | `owner/gym/reviews/summary` | `Api\ReviewController` | `summary` | — | 127 | `auth:sanctum` (group) |
| GET | `owner/gym/reviews` | `Api\ReviewController` | `index` | — | 128 | `auth:sanctum` (group) |
| POST | `owner/gym/reviews/{reviewId}/reply` | `Api\ReviewController` | `reply` | `whereNumber('reviewId')` | 130–131 | `auth:sanctum` (group) |
| POST | `reviews` | `Api\ReviewController` | `store` | — | 151 | `auth:sanctum` (group) |

Six routes in, six routes out. Same methods, same URIs, same controllers, same actions, same
constraint on `reviewId`, and all six still sit inside the `auth:sanctum` group, so none of them
became public. A grep for `ReviewController` and `PayoutController` in `routes/api.php` returns
each of the six route lines exactly once — nothing was duplicated and nothing was dropped.

Placement: the payouts group went next to `owner/gym/invoices` and `owner/gym/bookings` so the
money-related owner routes sit together, and the reviews group went straight after the bookings
group. The traveller's `POST reviews` went at the end of the auth group, next to the traveller
`bookings` group, because it is a traveller route rather than an owner one. Two `use` statements
were added at the top of the file for the two controllers, in the existing alphabetical-ish order.

`routes/reviews.php` and `routes/payouts.php` are deleted. `routes/` now holds `api.php`,
`channels.php`, `console.php`, `health.php` and `web.php`. The last four are pre-existing framework
files loaded by `app/Providers/RouteServiceProvider.php` (or by Laravel itself) and were out of
scope — the user's "one route file" instruction was about Bravo's and Charlie's two files.

`php -l routes/api.php` passes.

---

## 2. Findings, worst first

### Fixed

**1. Strict comparison on an uncast column could lock an owner out of replying.**
`app/Http/Controllers/Api/ReviewController.php`, the ownership check in `reply()` (was line 125).
The code read `if ($review->gym_id !== $gym->id)`. `Review` casts `rating` and `replied_at` but not
`gym_id`, so that attribute is whatever the database driver hands back. Eloquent does cast the
primary key `id` to int, so if the driver ever returns `gym_id` as the string `"7"`, the strict
compare `"7" !== 7` is true and the owner is told the review belongs to another gym — for their own
review. This fails closed, so it is not a data leak, but it would break the reply button outright.
Fixed: both sides are cast to int before comparing, with a comment saying why.

**2. A failed "Load more" wiped the whole Reviews page.**
`C:\frontend\app\dashboard\reviews\page.tsx`, the `catch` in `loadMore` (was line 144). It set the
page-level `errorMessage`, and the render branches treat a non-empty `errorMessage` as "replace the
page with an error panel". So an owner with reviews on screen who clicked "Load more" and hit a
network blip lost the entire list, and the only button offered was a "Try again" that reloads page
one. Fixed: `loadMore` now writes to its own `loadMoreError` state, shown as one line under the
"Load more reviews" button, and the list stays on screen.

**3. Review pagination had no tiebreaker.**
`app/Http/Controllers/Api/ReviewController.php`, `index()`. It ordered by `created_at` descending
only. Two reviews saved in the same second have an undefined order between them, so "Load more"
could repeat one review and skip another. Fixed: added `->orderByDesc('id')` as a second sort,
matching what Charlie already did in `PayoutController::index`. This is free in index terms —
InnoDB appends the primary key to every secondary index, so the `(gym_id, created_at)` index
already satisfies `ORDER BY created_at DESC, id DESC`.

### Left, and why

**4. `settlements` has no index covering the columns the payout queries filter and sort on.**
`app/Http/Controllers/Api/PayoutController.php`, lines 46–62 and 89–95. The four summary aggregates
filter on `gym_id` and then `payout_status`; the history query filters `gym_id` and sorts by
`created_at`. From `database/migrations/2026_07_22_161328_create_bookings_and_settlements_table.php`
the only usable index is the foreign-key index on `gym_id`. So each aggregate seeks one gym's rows
and then checks `payout_status` row by row, and the history query filesorts one gym's rows. That is
cheap for a gym with fifty settlements and expensive for one with fifty thousand. Charlie flagged
this and recommended `(gym_id, payout_status)` and `(gym_id, created_at)` without writing a
migration. I left it the same way: adding indexes is a schema change on a database that serves real
customers, and that is the user's decision, not mine. It is in the required-steps list below.

**5. The Reviews filter chips only filter the fifteen reviews already loaded.**
`C:\frontend\app\dashboard\reviews\page.tsx`, `filteredReviews` (around line 173). The header
counts are gym-wide, from the summary endpoint, but the chips filter client-side over whatever
pages have been fetched. A gym with two hundred reviews clicking "3 Stars & Below" sees only the
low-star reviews out of the fifteen on screen, next to a header saying there are two hundred
reviews. It is misleading rather than wrong. Fixing it properly means a `rating` query parameter on
the index endpoint, which is a new feature, so I left it. Bravo documented the same limitation.

**6. Nothing excludes a settlement whose booking was later cancelled or expired.**
`app/Http/Controllers/Api/PayoutController.php`, every query. `bookings.status` has `cancelled` and
`expired`, and the read path never looks at it. If the cancellation path does not delete or zero the
settlement row, a cancelled booking's payout is still counted inside `pending_amount` and presented
to the owner as money they are owed. Charlie raised this as a risk; I confirmed by reading that
nothing in the controller filters on booking status. I did not change behaviour, because the fix
depends on what the write path actually does, which neither of us audited. This is the most likely
way a real money figure on this page could be wrong.

**7. The reply endpoint distinguishes "no such review" from "another gym's review".**
`app/Http/Controllers/Api/ReviewController.php`, `reply()`. A missing id gets 400
`review_not_found`; an existing id belonging to someone else gets 403 `not_your_review`. That is a
small enumeration oracle: an owner can learn which review ids exist on the platform. The task
explicitly required a 403 for another gym's review, so I left it. Worth knowing it exists.

**8. A traveller can be blocked from reviewing a second visit.**
`app/Http/Controllers/Api/ReviewController.php`, `store()`, lines 160–184. When no `booking_id` is
sent, the controller takes the most recent paid booking at that gym and returns 409
`already_reviewed` if that booking already has a review — even when an older unreviewed paid
booking exists. The caller can work around it by naming a `booking_id`, but the plain call fails.
Left, because "most recent unreviewed" versus "most recent" is a product decision. Question for
Bravo below.

**9. A concurrent double post returns 500 instead of 409.**
`app/Http/Controllers/Api/ReviewController.php`, `store()`, lines 178–192. Two simultaneous
requests for the same booking both pass the `exists()` check; the second one hits the unique index
on `booking_id` and throws, which the handler turns into a 500. Rare and not harmful. Left.

**10. The Reviews page renders a blank body if the summary comes back as `null`.**
`C:\frontend\app\dashboard\reviews\page.tsx`, lines 219–229 after my edit. All three content
branches are gated on `summary` being truthy, and there is no `else`. With today's backend this
cannot happen — `ApiResponse::ok` only nulls `data` when the array is empty, and the summary payload
always carries three keys — so it is a latent gap rather than a bug. Left.

### Informational

**11.** `ReviewController` lives in `app/Http/Controllers/Api/` while every other owner endpoint
lives in `app/Http/Controllers/Api/Owner/`. Bravo did this deliberately because the controller
serves both the owner and the traveller, and said so. Defensible, but it breaks the local
convention.

**12.** `ReviewController` carries its own private `forbidden()` helper that rebuilds the response
envelope by hand, because `App\Helpers\ApiResponse` has no `forbidden()` method. The envelope shape
matches the rest exactly. A later two-line move into `ApiResponse` would tidy it.

**13.** `PayoutController::summary` runs four separate aggregate queries. They are all genuine SQL
aggregates — no settlement rows are pulled into PHP and summed there, which was the requirement —
but one `SELECT SUM(CASE WHEN ...)` would do the same work in one round trip instead of four.

### Checks that came back clean

These are the things the review was specifically hunting for, and they are all in order.

- **Cross-gym scoping.** All five owner endpoints resolve the gym as `$request->user()->gym`, bail
  out with a 400 `gym_not_found` when there is none, and then scope every query to that gym — the
  reviews endpoints through `$gym->reviews()`, the payouts endpoints through
  `Settlement::where('gym_id', $gym->id)`. That is the same pattern as
  `app/Http/Controllers/Api/Owner/BookingController.php` and
  `app/Http/Controllers/Api/Owner/InvoiceController.php`, not a new invention. No gym id, gym slug
  or settlement id is ever read from the URL, the query string or the body, and neither route group
  has an id segment. The one endpoint that does take a `gym_id` from the body, `POST /reviews`,
  only accepts it in combination with a paid booking belonging to the authenticated user at that
  same gym, so it cannot be used to write into another gym's data.
- **Authorisation on writes.** `reply` checks `$review->gym_id` against the owner's gym before any
  write and returns 403. `store` requires a `Booking` with the caller's `user_id`, the requested
  `gym_id`, and `status = 'paid'`, and returns 403 `no_paid_booking` otherwise — confirmed against
  the bookings migration, where `paid` is a real enum value.
- **N+1.** `ReviewController::index` eager-loads `['user', 'booking']`;
  `PayoutController::index` eager-loads `booking:id,booking_ref`. Both are paginated, 15 and 20 per
  page. The reviews list uses the `(gym_id, created_at)` composite index created by Bravo's
  migration. `ReviewController::summary` is a single `GROUP BY rating` query; the average and total
  are worked out from those five numbers in PHP, so there is no second query. Charlie's totals are
  SQL `SUM`/`COUNT`, not rows summed in PHP.
- **Invented data.** Nothing. No mock array, no fallback figure, no hardcoded UPI id — the old
  `irontemple@paytm` and the invented ₹31,240 are gone, and `upi_id` is read live off the gym
  record. A grep of both pages for `irontemple`, `31240`, `mock`, `sample`, `dummy` and `fake`
  returns nothing. Both pages wipe their state to empty in the `catch` and show an error panel with
  a "Try again" button, so a failed call can never paint an invented number. The `.sample-notice`
  banner is gone from both pages; the only remaining use in the source tree is
  `app/dashboard/analytics/page.tsx`, which was out of scope and was left alone.
- **Hardcoded API base URL.** Neither page has one. Both import `axiosInstance` from
  `@/utils/axios/axiosClient`, which builds its `baseURL` from `NEXT_PUBLIC_BACKEND_DEV_URL` or
  `NEXT_PUBLIC_BACKEND_PROD_URL` and attaches the bearer token in its request interceptor. A grep
  of both pages for `http://`, `https://`, `localhost`, `127.0.0.1` and `baseURL` returns nothing.
- **Redux.** Untouched. `git status` in `C:\frontend` lists four modified files and no new ones;
  nothing under `store/` is modified, no slice was added, and neither page imports `useSelector`,
  `useDispatch` or anything from `@/store`. The redux-persist rehydration trap was not walked into,
  because neither agent went near redux.
- **Empty states.** A brand-new gym with no reviews gets a "No reviews yet." panel explaining that
  travellers can review after their pass is paid. A brand-new gym with no settlements gets a "No
  payouts yet." panel instead of a big ₹0 hero, and if its UPI id is missing the panel adds a line
  telling the owner to add one. Both read as "nothing yet", not as a broken page.
- **Money colour.** `C:\frontend\app\dashboard\payouts\page.tsx` defines
  `MONEY_COLOR = { color: "var(--text-primary)" }` and applies it to the hero amount, every stat
  card value and all three money columns of the history table. No money figure uses the chartreuse
  brand colour anywhere on either page.

---

## 3. What I fixed myself

- `C:\xampp\htdocs\Gym\gym-website\.claude\worktrees\multiple-agents-2ec97c\routes\api.php` — the
  six routes inlined, two `use` statements added.
- `C:\xampp\htdocs\Gym\gym-website\.claude\worktrees\multiple-agents-2ec97c\routes\reviews.php` —
  deleted.
- `C:\xampp\htdocs\Gym\gym-website\.claude\worktrees\multiple-agents-2ec97c\routes\payouts.php` —
  deleted.
- `C:\xampp\htdocs\Gym\gym-website\.claude\worktrees\multiple-agents-2ec97c\app\Http\Controllers\Api\ReviewController.php`
  — int casts on both sides of the reply ownership check (finding 1), and `->orderByDesc('id')`
  added as a pagination tiebreaker in `index` (finding 3).
- `C:\frontend\app\dashboard\reviews\page.tsx` — a separate `loadMoreError` state so a failed
  "Load more" no longer replaces the page (finding 2).

Nothing else was changed. I did not touch the analytics page, the search page,
`C:\frontend\app\globals.css`, `C:\frontend\components\search\SearchMap.tsx`,
`app/Models/Review.php`, `app/Models/Gym.php`, `app/Models/Settlement.php`, the migration, or
`PayoutController`.

---

## 4. The two unexplained frontend files

`C:\frontend` shows `app/globals.css` and `components/search/SearchMap.tsx` as modified, and
neither was in Bravo's or Charlie's scope. I read both diffs. They do not belong to this work.

`SearchMap.tsx` gains about 150 lines of opening-hours logic for the map's place card: an
`OpeningHour` type, a `formatTime` helper that turns `"06:00:00"` into `"6:00 AM"`, a `toMinutes`
comparison helper, a `findHoursForDay` lookup and a `buildOpenStatus` function that produces
"Open · Closes 10:00 PM" or "Closed · Opens 6:00 AM Sat", returning null when the owner has not set
usable hours. `globals.css` gains exactly the classes that code needs — `.map-preview__facts`,
`.map-preview__open`, `.map-preview__closed` — plus their dark-theme overrides and a rebuild
marker. The two changes are one piece of work on the search map's preview card, which matches the
search-page design direction in the project memory, and has nothing to do with reviews or payouts.

So: pre-dated this crew's work, or the user's own uncommitted work in progress. I did not revert
them, did not clean them up, and did not include them in any commit.

---

## 5. Questions for Bravo

1. Your migration puts `$table->unique('booking_id')` on the same column as a
   `foreignId('booking_id')->nullable()->constrained()`. On MySQL 8 the foreign key already needs a
   backing index. After `php artisan migrate`, does `SHOW INDEX FROM reviews` show one index on
   `booking_id` or two? If two, is the duplicate intended?
2. `summary` builds its per-star counts with
   `selectRaw('rating, COUNT(*) as total')->groupBy('rating')->pluck('total', 'rating')`. Two
   things to confirm. First, which Laravel version did you check `pluck` against — in some versions
   the query builder replaces the select list when plucking, which would discard the `COUNT(*) as
   total` expression entirely. Second, does the MySQL server this deploys to run with
   `ONLY_FULL_GROUP_BY` enabled, and does that query pass under it?
3. `app/Models/Review.php` casts `rating` and `replied_at` but not `gym_id`, `user_id` or
   `booking_id`. I had to add explicit int casts inside the reply ownership check because of that.
   Would you rather the integer casts went on the model, so every future comparison against those
   columns is safe without remembering?
4. The filter chips on the Reviews page filter only the reviews already loaded in the browser,
   while the header counts are gym-wide from the summary endpoint. For a gym with two hundred
   reviews, "3 Stars & Below" therefore shows a list that contradicts the header. Is a `rating`
   query parameter on the index endpoint a follow-up you want, and until it exists, should the chip
   be hidden or relabelled?
5. In `store`, when no `booking_id` is sent you take the user's most recent paid booking at that
   gym and return 409 `already_reviewed` if it already has a review — even when an older paid
   booking of theirs at the same gym has no review. Was that intended, or should it pick the most
   recent *unreviewed* paid booking?
6. Two concurrent `POST /reviews` for the same booking both pass your `exists()` check, so the
   second one hits the unique index and surfaces as a 500 rather than your 409 `already_reviewed`.
   Do you want the insert wrapped so a duplicate-key error returns the 409?
7. `replied_at` is written, returned in the payload, and never displayed by the page. Keep it in the
   response for a future "replied 2 days ago" line, or drop it?

## 6. Questions for Charlie

1. Your `summary` queries filter `settlements.payout_status`, and there is no index covering it —
   the only usable index on that table is the foreign-key index on `gym_id`. Please confirm the
   actual `EXPLAIN` plan for `select sum(payout_amount) from settlements where gym_id = ? and
   payout_status = 'paid'` against a gym with a large number of settlements, and say whether you
   want `(gym_id, payout_status)` and `(gym_id, created_at)` written as a migration now or left as
   a note.
2. `lifetime_earnings` sums only `payout_status = 'paid'`, and the stat card labels it "All Time
   Paid Out". Does an owner anywhere need a single "total earned, paid or not" figure, or is the
   paid/pending split the final answer?
3. Nothing in your read path looks at `bookings.status`, so a settlement whose booking later moved
   to `cancelled` or `expired` is still counted in `pending_amount`. Did you check whether the
   cancellation path deletes the settlement row, zeroes it, or leaves it alone? If it leaves it
   alone, the owner is being shown money they are not owed, and that needs fixing before this page
   is trusted.
4. `total_commission` spans paid and pending settlements, while `lifetime_earnings` next to it is
   paid-only. Those two cards sit side by side on the same row with the labels "Platform
   Commission" and "All Time Paid Out", computed on different bases. Is that the comparison you
   intended an owner to make?
5. `summary` issues four separate aggregate queries. Any objection to collapsing them into one
   `SELECT SUM(CASE WHEN payout_status = 'paid' THEN payout_amount ELSE 0 END), ...` so a page load
   costs one round trip instead of four?
6. The hero note tells the owner their pending amount is "transferred to your UPI manually". Did
   you look for a payout schedule in the worker repo as well as this one, or only here? If you only
   checked this repo, that line is an unverified claim about how the business pays gyms.
7. You send `date` as `Y-m-d` while `Owner\BookingController` sends `d M Y`, and you noted the
   inconsistency. Do you want the rest of the owner API moved to `Y-m-d` as a follow-up, or should
   this endpoint match the existing `d M Y` instead?

---

## 7. What is still required before any of this works, in order

1. **Review and run the reviews migration.** `database/migrations/2026_12_10_000000_create_reviews_table.php`
   has never been executed — this worktree has no `vendor/` and running it is the user's call, not
   mine. Until the `reviews` table exists, all four review endpoints return a 500 and the Reviews
   page shows its error state rather than its empty state. The payouts endpoints need no migration;
   `settlements` already exists.
2. **Decide on the two settlement indexes** (finding 4), before the table grows rather than after.
3. **Deploy the backend before or together with the frontend.** The project memory notes that the
   frontend talks to a remote backend, so local Laravel edits are invisible until deployed. Both
   rewritten pages are useless against a backend that does not yet have these six routes.
4. **Exercise all six endpoints once, as two different owner accounts**, and confirm each owner sees
   only their own reviews and only their own money. Also call `POST /owner/gym/reviews/{id}/reply`
   with another gym's review id and confirm the 403. The scoping reads correctly, but it has never
   been run.
5. **Build the traveller-facing review form.** `POST /api/reviews` exists and has no caller anywhere
   in `C:\frontend`. Until a traveller can submit a review, the `reviews` table stays empty and the
   owner's Reviews page shows "No reviews yet." forever. This is the biggest functional gap in
   Bravo's work, and Bravo said so.
6. **Confirm who writes `settlements` rows, and what happens on cancellation** (finding 6), before
   treating the pending figure as real money owed.

---

## 8. What remains unverified

Stated flatly, with no softening.

- No backend code was executed at all. No `php artisan`, no `tinker`, no `route:list`, no HTTP call.
  Not one of the six endpoints has ever responded. I cannot say they work.
- No database was touched, read or written. I have never seen a `reviews` row or a `settlements`
  row. Every column name, type and enum value below is read off the migrations, not off the server.
- The `reviews` table does not exist. The migration is unrun and must stay unrun until the user runs
  it.
- No query plan was seen. Every claim in this document about which index a query uses is inference
  from the migrations, not `EXPLAIN` output.
- Neither page was opened in a browser. `npx next build` in `C:\frontend` passes — compiled
  successfully in 20.3s, the TypeScript step ran clean, all 18 routes generated including
  `/dashboard/payouts` and `/dashboard/reviews` — but a build type-checks, it does not render. The
  loading, error and empty states of both pages have never been looked at on screen. The only
  warning in the build is the pre-existing "middleware file convention is deprecated" notice, which
  is unrelated.
- Cross-gym isolation is verified by reading the code, not by calling the API as two owners.
- `php -l` passes on every PHP file I touched: `routes/api.php`, `ReviewController.php`,
  `PayoutController.php`, `Review.php`, `Gym.php` and the migration. That is a syntax check and
  nothing more.

---

## 9. Verdict

The work is sound and, more importantly, honest. The thing that mattered most — an owner reading
another gym's reviews or another gym's money — is not possible here: every owner endpoint resolves
the gym from the authenticated user and scopes every query to it, using the same pattern the
existing owner controllers use. The invented data is genuinely gone from both pages, there is no
fallback that paints a fake number when a call fails, no hardcoded base URL, no redux change, and
no chartreuse money. The list endpoints eager-load and the totals are SQL aggregates. Three real
defects existed and are fixed.

It is not shippable yet, and three things block it:

1. The `reviews` migration has not been run, so the review endpoints cannot work. This is the
   user's call to make.
2. Not one endpoint has ever been called. Six new routes going live without a single live request
   against them is not something I will call shippable on a codebase handling real customers.
3. `POST /api/reviews` has no caller in the frontend, so the Reviews feature has no way to collect
   data. The page is honest, but it will say "No reviews yet." indefinitely until someone builds
   the traveller's review form.

Finding 6 — settlements for cancelled bookings possibly being counted as pending money — is not a
blocker for shipping the page, because the page only mirrors what the table says. It is a blocker
for trusting the number on it, and it should be answered before an owner is told what they are
owed.

---

## 2026-12-11 — second review

Second pass as reviewer. Bravo opened reviews up the way Google reviews work — public reading, any
logged-in user writing — and Charlie made the homepage's gym cards and hero stats read real data.
My job again was to collapse their temporary route files into `routes/api.php`, check the code
rather than their reports, fix what was broken, and write down what is left.

This time the checkout has `vendor/`, so I could run `php artisan`. I used it read-only: route
listing, read-only `SELECT`s, and GET calls to the two new public endpoints. I never ran the
migration and never wrote a single row to any database.

A note on the repository state: while I was reviewing, both repos were committed by someone else.
The backend work is now `fe7021b` (Bravo and Charlie plus my route merge) and `a484be6` (my
controller fixes); the frontend is `2bec760` and `a7147f0` (my component fix). My changes are inside
those commits rather than sitting in the working tree.

### 1. The route merge

Two temporary files existed and neither survives. `routes/reviews_v2.php` and `routes/featured.php`
are inlined into `routes/api.php` and deleted. No `require` is left behind. `routes/` now holds
`api.php`, `channels.php`, `console.php`, `health.php` and `web.php` — the last four are
pre-existing framework files loaded by the framework or `RouteServiceProvider`.

#### Before — what the two files held

| Method | URI | Controller | Action | Constraint | Intended placement |
| --- | --- | --- | --- | --- | --- |
| GET | `/gyms/{gymId}/reviews` | `Api\ReviewController` | `publicIndex` | `whereNumber('gymId')` | public, no middleware |
| POST | `reviews` | `Api\ReviewController` | `store` | — | inside `auth:sanctum` (replaces the line already in `api.php`) |
| PUT | `reviews/{reviewId}` | `Api\ReviewController` | `update` | `whereNumber('reviewId')` | inside `auth:sanctum` |
| GET | `/gyms/featured` | `Api\FeaturedGymController` | `index` | — | public, before `/gyms/{id}` |

#### After — `php artisan route:list --no-ansi`, filtered

```
  GET|HEAD  api/gyms/featured ........................................................ Api\FeaturedGymController@index
  GET|HEAD  api/gyms/{gymId}/reviews ................................................ Api\ReviewController@publicIndex
  GET|HEAD  api/owner/gym/reviews ......................................................... Api\ReviewController@index
  GET|HEAD  api/owner/gym/reviews/summary ............................................... Api\ReviewController@summary
  POST      api/owner/gym/reviews/{reviewId}/reply ........................................ Api\ReviewController@reply
  POST      api/reviews ................................................................... Api\ReviewController@store
  PUT       api/reviews/{reviewId} ....................................................... Api\ReviewController@update
```

Four routes went in and four came out. `POST api/reviews` appears exactly once — the line that was
already in `api.php` was kept and Bravo's copy of it was dropped, so the route is not declared
twice. The three owner routes in that list are from the first review and are unchanged.

The middleware split is the whole security model of this feature, so here it is from
`route:list -v` rather than from reading:

```
  GET|HEAD  api/gyms/featured ........................................................ Api\FeaturedGymController@index
            api
  GET|HEAD  api/gyms/{gymId}/reviews ................................................ Api\ReviewController@publicIndex
            api
  POST      api/reviews ................................................................... Api\ReviewController@store
            api
            App\Http\Middleware\Authenticate:sanctum
  PUT       api/reviews/{reviewId} ....................................................... Api\ReviewController@update
            api
            App\Http\Middleware\Authenticate:sanctum
```

The two reads are public. The two writes carry `Authenticate:sanctum`. That is what both agents
asked for.

The `whereNumber` constraints survived the move. Read back out of the router at runtime:

```
GET|HEAD  api/gyms/{gymId}/reviews                wheres={"gymId":"[0-9]+"}
PUT       api/reviews/{reviewId}                  wheres={"reviewId":"[0-9]+"}
POST      api/owner/gym/reviews/{reviewId}/reply  wheres={"reviewId":"[0-9]+"}
```

`/gyms/featured` is registered above `/gyms/{id}`, as Charlie asked, and appears above it in the
route list. It needs no constraint of its own. One `use` statement was added for
`FeaturedGymController`; `ReviewController` was already imported.

### 2. Findings, worst first

#### 1. HIGH — the homepage still states invented prices as current. Left.

`C:\frontend\app\page.tsx`, the pricing section at roughly lines 417 to 458. Line 420 reads
"Prices are set by each gym. These are the lowest prices you'll find on gymXpass right now." Under
it sit four hardcoded cards: 1 Day "From ₹199", 3 Days "From ₹549", 7 Days "From ₹999", 1 Month
"From ₹2,999", with a "Most booked" badge on the seven-day card.

I read the real plan rows. The cheapest enabled plan at each duration is 1 Day ₹100, 3 Day ₹250,
7 Day ₹500 and 1 Month ₹1,000. Every one of those four figures is wrong, each is inflated two to
three times over, and the copy above them explicitly claims they are current. "Most booked" is an
invented claim about booking volume — nothing in the schema counts bookings per plan duration.

It is now one section below Charlie's new card grid, which honestly prints ₹100 for the same gym.
This is the same defect class the task names, and it is the loudest untruth left on the page, worse
than the city ticker because it is money and because the sentence above it asserts it is live.
Charlie's report does not mention this section.

Left, not fixed. An honest version needs either a new "cheapest enabled plan per duration" field on
the featured endpoint, which is a feature I was told not to add, or a rewrite of the claim, and
choosing new marketing copy is not mine to make. Either path is a small change; the decision is not.

#### 2. MEDIUM — a user could stamp "Verified booking" on a visit they never paid for. Fixed.

`app/Http/Controllers/Api/ReviewController.php`, `findBookingIdFor()`. Before the fix the
`status = 'paid'` filter lived only in the `else` branch, so when the caller sent a `booking_id` the
query filtered on `user_id`, `gym_id` and `id` and nothing else. The caller picks that id, and the
owner dashboard renders "Verified booking · <ref>" from the resulting `booking_ref`
(`C:\frontend\app\dashboard\reviews\page.tsx`, around line 424). So a user could pass their own
pending or cancelled booking and have the owner's dashboard vouch for a paid visit that never
happened. Fixed: the paid filter now applies in both branches, and a named `booking_id` is still
only accepted when it is one of the caller's own paid bookings at that gym.

#### 3. MEDIUM — a failed "Load more" wiped the whole reviews pane. Fixed.

`C:\frontend\components\GymReviews.tsx`. The `catch` inside `loadMore` set the component-level
`errorMessage`, and the component early-returns an error block whenever `errorMessage` is set
(around line 187). A network blip on the next page therefore threw away the reviews on screen, the
average, the star bars and the write form. This is the identical defect I fixed in
`app/dashboard/reviews/page.tsx` during the first review, reintroduced in the new component. Fixed
the same way: a separate `loadMoreError`, rendered as one line under the button, with the list left
alone.

#### 4. MEDIUM — the public endpoint read the reviewer's phone number and email. Fixed.

`ReviewController::publicIndex()` and `myReviewFor()` used `with('user')`, which loads whole `users`
rows. `formatPublic()` only ever emits seven fields, so nothing leaked — I confirmed that against
real output, see the clean checks below. But `phone` and `email` sit on that same row,
`User::$hidden` covers only `remember_token`, and this is the most public route in the application.
Fixed: both calls now use `with('user:id,name,avatar')`. The response is byte-identical afterwards
and the query reads `select id, name, avatar from users where users.id in (2, 7, 8)`. The protection
is now "the data was never fetched" rather than "one method remembered to be careful".

#### 5. MEDIUM — the featured endpoint scans the whole gyms table, and Charlie's query claim is wrong. Left.

`app/Http/Controllers/Api/FeaturedGymController.php`, lines 42 to 60. Charlie's report says the two
review subqueries are "one indexed lookup per returned gym, which with `LIMIT 4` is four lookups".
`EXPLAIN` on the real query says otherwise:

```
PRIMARY            gyms     type=ALL  possible_keys=NULL  Extra=Using where; Using filesort
DEPENDENT SUBQUERY reviews  type=ref  key=reviews_gym_id_created_at_index  Extra=Using index
DEPENDENT SUBQUERY reviews  type=ref  key=reviews_gym_id_created_at_index
```

`reviews_avg_rating` is a computed sort key, so MySQL has to evaluate both correlated subqueries for
every active gym, sort the whole set, and only then apply `LIMIT 4`. The real cost is two
subqueries per active gym plus a filesort on every homepage hit, not eight lookups, and
`gyms.status` has no index. With four gyms this is free. On what will be the hottest public route in
the app it does not scale. Left: the fix is an index migration, a stored rating column, or a cache,
and all three are the user's call.

#### 6. MEDIUM — the destructive migration will run itself on deploy. Left.

`database/migrations/2026_12_11_000000_make_reviews_one_per_user_per_gym.php` deletes rows, and
`.github/workflows/deploy.yml` line 23 runs `php artisan migrate --force` on every deploy. So
merging and deploying this runs the dedupe unattended, with nobody watching the output it prints.
I verified the migration itself is correct and that the server's empty table means it deletes
nothing there — but the local database holds two duplicate pairs and would lose four reviews, and
any other environment would behave the same. Left, because running or not running it is the user's
decision. It is first in the required-steps list below.

#### 7. LOW — reviews are an open spam surface with no throttle. Left, with a recommendation.

`routes/api.php` line 164, `POST api/reviews`. Any authenticated user may post one review per gym.
Signing up needs a phone number and an OTP, and the project's known-issues notes record a bypass on
that OTP path. So anyone who can mint accounts can mint one review per account per gym, and each
review moves a gym's public `average_rating` on the gym page, on the search cards and in the
homepage's ordering.

My opinion, since it was asked for: this is the most likely way these numbers get polluted in
practice, and the mitigation is one line — `->middleware('throttle:5,60')` on that route, or a named
limiter in `RouteServiceProvider` so the message matches the rest of the API. I did not add it,
because a throttle changes who gets served and that is a decision rather than a defect fix. I would
make that decision before the feature is public rather than after.

#### 8. LOW — the race before the unique index exists. Left, with a recommendation.

`ReviewController::store()` looks for an existing review and then inserts. Until the migration adds
`UNIQUE (gym_id, user_id)`, two simultaneous posts can both pass that check and both insert, leaving
one user with two reviews of one gym. After the migration the second insert raises a duplicate-key
error that surfaces as a 500 instead of the 409.

My opinion: both halves are closed by the same small change — wrap the insert and translate a
duplicate-key exception into the existing 409 `already_reviewed`. I left it because it is Bravo's
call; it is a question below.

#### 9. LOW — the homepage city ticker is fiction and is not flagged to a human. Left.

`C:\frontend\app\page.tsx`, lines 272 to 295. Ten hardcoded cities: Chennai, Udaipur, Manali,
Kolkata, Ahmedabad, Bengaluru, Mumbai, Goa, Delhi, Pune. I read the gyms table — the four active
gyms are in Rishikesh, dehradun, haldwani and ranibagh. Not one of the ten holds a gym. The
container carries `aria-hidden`, which hides it from a screen reader but not from the sighted
visitor who reads it as coverage, two sections above a now-real "4 Cities live".

The task asked me to confirm whether this is clearly flagged or silently presented as real. It is
not flagged: nothing on the page marks it as aspirational. Charlie disclosed it in his own report,
which is the honest thing to do, but the page does not. Left — it is decoration and a copy decision.

#### 10. LOW — platform stats count reviews of inactive and soft-deleted gyms. Left.

`FeaturedGymController::platformStats()`, lines 206 and 207. `Review::count()` and
`Review::avg('rating')` are unfiltered, while `active_gyms` and `cities` filter on
`status = 'active'`. A review of a gym that was later deactivated or soft-deleted still moves the
hero's "avg gym rating". All four local gyms are active, so I could not observe it.

#### 11. LOW — the gym page's rating pill goes stale after posting a review. Left.

`C:\frontend\components\GymDetails.tsx` reads `average_rating` from the gym payload fetched on page
load; `GymReviews` recomputes its own summary when the tab opens. Post a review and the pill keeps
the old figure until a reload. Bravo flagged this himself. Harmless, but it looks like a bug.

#### 12. Informational — the avatar URL breaks if avatars ever move to R2.

`ReviewController::avatarUrl()` returns `$request->getSchemeAndHttpHost() . Storage::url($path)`.
If the avatar disk ever becomes R2 — the project already has a `GYM_IMAGES_DISK` switch for gym
photos — `Storage::url()` returns an absolute URL and prepending the host yields
`http://host/https://...`. The pattern is pre-existing, copied from `ProfileController`, and was not
introduced here, but it is now on a public page.

#### 13. Informational — `echo` inside the migration.

`dropDuplicateReviews()` writes straight to stdout rather than through the migration's output
formatter. It works, and in CI it lands in the deploy log, which for a destructive step is what you
want.

### 3. Checks that came back clean, with the proof

- **No reviewer identity leak.** Real response from `GET /api/gyms/4/reviews`: every review carries
  exactly `id, rating, comment, owner_reply, created_at, reviewer_name, reviewer_avatar_url`. No
  phone, no email, no user id, no booking reference, no home city. `my_review` is `null` for an
  unauthenticated caller. After finding 4 was fixed the endpoint does not even read the phone or
  email columns. This is the same discipline `GET /gyms/{id}` follows for `qr_token` and `upi_id`.
- **Authorisation on writes.** Both write routes carry `Authenticate:sanctum`, proven above, so an
  unauthenticated caller never reaches the controller. `update()` compares
  `(int) $review->user_id` against `(int) $request->user()->id` before any write and returns 403
  `not_your_review`, with the int casts Bravo took from my first-round fix. The duplicate case
  returns 409 `already_reviewed` from an explicit check, subject to finding 8.
- **The migration, verified against the real database read-only.** `SHOW INDEX FROM reviews` returns
  `PRIMARY`, `reviews_booking_id_unique`, `reviews_user_id_foreign` and
  `reviews_gym_id_created_at_index` on `(gym_id, created_at)`. So there is exactly one index on
  `booking_id` — the unique one — which means the `booking_id` foreign key depends on it and Bravo's
  add-a-plain-index-then-drop-the-unique order is not tidiness, it is required. There is also no
  separate `reviews_gym_id_foreign`: the composite index backs that key, which answers my
  first-round question. The dedupe query finds exactly two duplicate pairs, gym 1 with user 2 at two
  rows and gym 4 with user 2 at four rows, so it deletes one plus three and leaves 14 of 18 reviews
  — Bravo's figure of 4 deletions confirmed by measurement rather than trust. It touches no
  single-review pair, so on the server's empty table it deletes nothing and the two index steps
  still run. `down()` says plainly that deleted reviews do not come back, which is honest.
- **No N+1 anywhere.** Counted from `DB::getQueryLog()` on real calls.
  `GET /api/gyms/featured` runs ten queries with four gyms and would run ten with forty: one gym
  query, four eager loads keyed `gym_id IN (...)`, five stat aggregates. `GET /api/gyms/{id}/reviews`
  runs five: the gym, the paginator count, the page, one eager load covering every reviewer, and one
  grouped summary.
- **Indexes.** Both review subqueries are `type=ref` on `reviews_gym_id_created_at_index`, one of
  them index-only. The public list's `order by created_at desc, id desc` is served by that same
  index, with the id as a tiebreaker so paging never repeats a review. The gyms table scan is
  finding 5.
- **The owner dashboard still works after Bravo's refactor.** He moved the summary arithmetic into a
  shared `ratingSummary()` helper. I called the owner endpoints with a resolved owner, read-only:
  `summary` returns `{"average_rating":4.3,"total_reviews":6,"counts":{"1":0,"2":0,"3":1,"4":2,"5":3}}`,
  the same shape as before, and `index` still returns its ten fields including `reviewer_city` and
  `booking_ref`, which is fine behind `auth:sanctum`.
- **No invented data in the new code.** The real featured response gives gym 4 "Day pass ₹100",
  gym 1 "10-day pass ₹350", gym 3 "1-month pass ₹10,000", and gym 2 `price: null`, which the card
  prints as "No pass listed". No day rate is ever derived by dividing a longer pass, and disabled
  plans are excluded inside the eager-load constraint, so a disabled price cannot reach a card. The
  strict `$plan->duration === 1` comparison is safe because `GymPlan` casts `duration` to integer —
  I checked, after the same class of bug bit the reply check in round one. A gym with no reviews gets
  `average_rating: null` and the card prints "New", never a score of 0. All four hardcoded
  `brand-card` blocks are gone from `app/page.tsx`, and no mock array survives in either new
  frontend file. Finding 1 is the exception, and it is in a section neither agent rewrote.
- **Empty states.** A gym with no reviews: `GymReviews` hides the rating hero entirely, so nothing
  reads `average_rating` as a number, and prints "No reviews yet. Be the first to review this gym."
  A platform with no reviews at all: `stats.average_rating` is null and the hero drops the line,
  `reviewsLabel(0)` prints "No reviews yet", and an empty gym list prints "No gyms listed yet." No
  zero anywhere pretending to be data, and no `.toFixed` on a null.
- **Redux.** No slice added and the store root untouched. `GymReviews` reads only
  `state.user.isLoggedIn`, which already exists in `store/slices/userSlice.ts` with `false` in
  `initialState`, so the redux-persist trap where a newly added field rehydrates as `undefined` is
  not triggered. The two new fields on the `Gym` type are optional, and the rating pill is gated on
  `typeof currentGym?.average_rating === "number"`, which covers both a null rating and a gym object
  persisted before those fields existed.
- **No hardcoded base URL.** Both `app/page.tsx` and `components/GymReviews.tsx` go through
  `axiosInstance` from `@/utils/axios/axiosClient`.
- **Money colour.** The card price uses `var(--text-primary)`; the login link in the reviews pane
  uses `var(--brand-link)`, not flat brand chartreuse on near-white.

### 4. What I fixed myself

- `C:\xampp\htdocs\Gym\gym-website\routes\api.php` — four routes inlined in the house style, one
  `use` statement added, the existing `POST reviews` line kept rather than duplicated.
- `C:\xampp\htdocs\Gym\gym-website\routes\reviews_v2.php` — deleted.
- `C:\xampp\htdocs\Gym\gym-website\routes\featured.php` — deleted.
- `C:\xampp\htdocs\Gym\gym-website\app\Http\Controllers\Api\ReviewController.php` — the paid-booking
  filter applied in both branches of `findBookingIdFor()` (finding 2), and column-limited eager loads
  in `publicIndex()` and `myReviewFor()` (finding 4).
- `C:\frontend\components\GymReviews.tsx` — a separate `loadMoreError` so a failed "Load more" no
  longer replaces the pane (finding 3).

Nothing else was touched. I did not edit the migration, `FeaturedGymController`, `GymController`,
`NearbyGymController`, `app/page.tsx`, `GymDetails.tsx`, `Interface.ts`, `README.md`, the analytics
page or the search page.

### 5. Questions for Bravo

1. Until the unique index exists, two simultaneous `POST /api/reviews` calls can both pass your
   existing-review check and both insert; once it exists, the second insert raises a duplicate-key
   error that surfaces as a 500 instead of your 409. Do you want the insert wrapped so a
   duplicate-key exception is translated into the existing 409 `already_reviewed`? That closes both
   halves with one change.
2. You named the open spam surface yourself. If you do one thing about it, which do you prefer on
   `POST /api/reviews` — `->middleware('throttle:5,60')` on the route, or a named limiter in
   `RouteServiceProvider` so the response matches the rest of the API? And should
   `PUT /api/reviews/{reviewId}` be throttled too, since one review can be rewritten repeatedly?
3. `findBookingIdFor()` trusted any `booking_id` the caller sent so long as it was theirs at that
   gym, with no status filter, so a pending or cancelled booking could be attached and the owner
   dashboard would print "Verified booking" for it. I added `status = 'paid'` to both branches. Was
   the omission deliberate — is there a case where you want a non-paid booking recorded on a review?
4. Your round-one question is answered from the database: `SHOW INDEX FROM reviews` shows exactly one
   index on `booking_id`, the unique one, and no separate `reviews_gym_id_foreign` because the
   `(gym_id, created_at)` index backs that key. Given that, is the plain `reviews_booking_id_index`
   your migration leaves behind wanted for anything other than satisfying the foreign key — or
   would you rather drop the `booking_id` foreign key now that a booking is optional?
5. An owner can review their own gym, and nothing marks it as the owner's own review in the public
   list. Do you want a guard in `store()`, or a flag in the payload so the page can label it?
6. A user can edit their review after the owner has replied, so a public reply can end up answering
   text that no longer exists. Should `update()` clear `owner_reply` and `replied_at`, notify the
   owner, or keep leaving them alone as it does now?
7. `publicIndex()` returns 400 `gym_not_found` for a gym whose status is not `active`, so a gym that
   is temporarily deactivated loses its entire public review history. Is that intended, or should an
   inactive gym still show its reviews read-only?

### 6. Questions for Charlie

1. Your report says the review subqueries are "one indexed lookup per returned gym, which with
   `LIMIT 4` is four lookups". `EXPLAIN` on the real query disagrees: `gyms` comes back
   `type=ALL`, `possible_keys=NULL`, `Extra=Using where; Using filesort`, and both review subqueries
   are `DEPENDENT SUBQUERY`. Because `reviews_avg_rating` is a computed sort key, MySQL evaluates
   both subqueries for every active gym before it can sort and apply the limit. Do you accept that,
   and what is your preferred fix on what will be the app's hottest route — an index on
   `gyms.status`, a stored rating column maintained by an observer, or a cache?
2. The pricing section of `app/page.tsx` — the four "From ₹199 / ₹549 / ₹999 / ₹2,999" cards under
   copy reading "These are the lowest prices you'll find on gymXpass right now" — is still fully
   hardcoded, and the real cheapest enabled plans are ₹100, ₹250, ₹500 and ₹1,000. It now sits one
   section below your truthful card grid. Did you see it and decide it was out of scope, or did you
   miss it? And do you want a "cheapest enabled plan per duration" field added to `/gyms/featured`,
   or should that copy stop claiming to be live?
3. `platformStats()` runs `Review::count()` and `Review::avg('rating')` unfiltered, while
   `active_gyms` and `cities` filter on `status = 'active'`. A review of a deactivated or
   soft-deleted gym therefore still moves the hero's "avg gym rating". Intended, or should those two
   aggregates join to active gyms?
4. None of the ticker's ten cities has a gym — I read the gyms table, the four active gyms are in
   Rishikesh, dehradun, haldwani and ranibagh. `aria-hidden` hides it from screen readers but not
   from a sighted visitor who reads it as coverage. Do you want it cut, relabelled as cities you are
   opening in, or driven off the real distinct-city list?
5. "Travelers trained" is now the true 5 and "Cities live" the true 4, and you flagged that 5 may be
   too stark for a hero. What is your recommendation — keep it, drop the stat, or replace it with
   something truthful and larger such as total bookings or total check-ins?
6. The owner-earnings float on the homepage is labelled "Example · 3 day pass" and quotes a 10%
   platform fee. Is 10% the current commission? `settlements.commission_pct` is stored per booking,
   and your own round-one payouts example used 12%, so an example quoting a stale rate beside live
   figures is worth confirming.
7. The endpoint is uncached and the homepage is a client component fetching on mount, so every
   visitor triggers all ten queries and the cards are absent from the server-rendered HTML. If the
   homepage gets traffic, which comes first — a short `Cache::remember`, or moving the fetch
   server-side so the cards are in the initial HTML?

### 7. What must happen before this works, in order

1. **Read the migration and decide whether to run it.** It deletes rows, and
   `.github/workflows/deploy.yml` runs `php artisan migrate --force` on every deploy, so merging
   this to a deployed branch runs it unattended. Back up the `reviews` table first. On the server's
   empty table it deletes nothing; locally it deletes 4 of 18 reviews.
2. **Know that until that index exists, the one-review-per-gym rule is only a controller check**
   (finding 8).
3. **Deploy the backend before or with the frontend.** The gym page's Reviews tab and the whole
   homepage call routes that exist only after this merge; before that they show their error states.
4. **Decide on a throttle for `POST /api/reviews`** (finding 7). Before the feature is public, not
   after.
5. **Fix or re-word the hardcoded pricing section** (finding 1). It is the one place left where the
   page states a money figure as current and is wrong.
6. **Exercise the three write endpoints on a real server with two different accounts** —
   `POST /api/reviews`, `PUT /api/reviews/{reviewId}` and
   `POST /api/owner/gym/reviews/{reviewId}/reply`. I could not: all three write.
7. **Open the gym page's Reviews tab and the homepage in a browser.** Neither has been rendered.

### 8. What remains unverified

- **Every write path.** `store`, `update` and `reply` were never called, because calling them writes
  to the live local database. Their behaviour above is read off the code, not observed.
- **The migration has never run.** The `UNIQUE (gym_id, user_id)` index does not exist anywhere, and
  the dedupe has never executed. What it would delete was established with read-only `SELECT`s.
- **Nothing was rendered in a browser.** `npx next build` in `C:\frontend` compiled successfully in
  36.2s and the TypeScript step ran clean, which type-checks but does not paint. Nobody has seen the
  reviews pane, the star-picker form, a ₹10,000 card sitting next to a ₹100 one, or a cover photo on
  a homepage card — no gym in the local database has an image at all.
- **Nothing was tested against the deployed backend.** Everything I ran went through local MySQL at
  127.0.0.1, read-only.
- **The soft-deleted-gym case in finding 10** could not be observed; all four local gyms are active.
- **`GET /api/gyms/{id}` and `GET /api/gyms/nearby` with their two new fields were not called.** Only
  the featured endpoint and the public reviews endpoint were exercised over the kernel.
- `php -l` passes on every PHP file I touched, and on the migration and the three controllers I only
  read. That is a syntax check and nothing more.

### 9. Verdict

The code is good. Both agents followed the discipline that matters here: the public reviews endpoint
hand-builds a seven-field payload and I confirmed against a real response that no phone number,
email address or user id leaves the server; the homepage cards carry no invented gym, rating or
price and refuse to synthesise a day rate from a ten-day pass; the write routes sit behind Sanctum
and the edit path checks authorship before touching anything; neither of them went near redux. Four
defects existed and three are fixed, including one — a user being able to have the owner's dashboard
vouch for an unpaid visit — that mattered.

It is not ready to ship, and three things block it, none of them a coding problem:

1. **The destructive migration, which the deploy workflow will run on its own.** Somebody has to
   look at it and decide, with a backup taken first. Nothing else can land safely before that
   decision.
2. **The hardcoded pricing section on the homepage.** Replacing invented card prices while leaving
   four invented "lowest price right now" figures one section below them is a half-finished job, and
   the half that is left is the one quoting money.
3. **No throttle on an endpoint that any phone number can reach**, on a signup path with a known OTP
   bypass, writing to a number that is now shown publicly on three different pages.

Finding 5 — the featured query scanning and sorting every active gym — is not a blocker at four
gyms. It becomes one quietly, without anything breaking, which is why it is written down here with
its `EXPLAIN` output rather than left as a note.
