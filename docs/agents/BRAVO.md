# BRAVO — Reviews page now reads real data

This document describes the work done to replace the invented review data on the gym owner
dashboard with real data, end to end: a new `reviews` table, a `Review` model, a
`ReviewController`, a separate route file, and a full rewrite of the frontend Reviews page.

## Files created or changed

### Backend (`C:\xampp\htdocs\Gym\gym-website\.claude\worktrees\multiple-agents-2ec97c`)

Created:

- `database/migrations/2026_12_10_000000_create_reviews_table.php` — creates the `reviews` table.
- `app/Models/Review.php` — the Eloquent model, with `$fillable`, `$casts`, and the `gym()`,
  `user()` and `booking()` relations.
- `app/Http/Controllers/Api/ReviewController.php` — holds `index`, `summary`, `reply` and `store`.
- `routes/reviews.php` — the route definitions, written to be required from inside the existing
  `auth:sanctum` group in `routes/api.php`.
- `docs/agents/BRAVO.md` — this file.

Changed:

- `app/Models/Gym.php` — added one method, `reviews()`, a `hasMany(Review::class)` relation, placed
  right after the existing `checkIns()` method. Nothing else in that file was touched.

`routes/api.php` was deliberately **not** touched, as instructed. See the wiring section below.

### Frontend (`C:\frontend`)

Changed:

- `app/dashboard/reviews/page.tsx` — rewritten completely. It now calls the new endpoints, has a
  loading state, an error state with a "Try again" button, and a real empty state. The
  `.sample-notice` banner is gone, and so are all 42 invented reviews, the invented "Iron Temple
  Gym" name, the invented "4.8 / 42 reviews" header numbers and the invented "Platform average
  4.3 ★" tile.

No other frontend file was touched. No redux slice was added, the redux store root was not edited,
and no API base URL is hardcoded anywhere — the page imports the existing `axiosInstance` from
`@/utils/axios/axiosClient`, which already reads `NEXT_PUBLIC_BACKEND_DEV_URL` (or the prod URL,
depending on `NEXT_PUBLIC_ENV`) and already attaches the Sanctum bearer token in its request
interceptor.

## The `reviews` table

Columns: `id`, `gym_id` (foreign key to `gyms`, cascade on delete), `user_id` (foreign key to
`users`, cascade on delete), `booking_id` (nullable foreign key to `bookings`, null on delete),
`rating` (unsigned tiny integer, 1 to 5), `comment` (nullable text), `owner_reply` (nullable text),
`replied_at` (nullable timestamp), plus the usual `created_at` and `updated_at`.

Indexes:

- A unique index on `booking_id`, so one booking can produce at most one review. MySQL allows many
  rows to hold `NULL` in a unique index, so reviews that are not tied to a booking are still
  possible.
- A composite index on `(gym_id, created_at)`, which is exactly the shape of the dashboard list
  query ("this gym's reviews, newest first"), so that query never scans the table.
- `gym_id` and `user_id` also get their own indexes from the foreign key constraints.

The rating range (1 to 5) is enforced in the controller's validation rules, not by a database check
constraint, which matches how the rest of this codebase does it.

## API contract

Every response uses the project's standard `ApiResponse` envelope:
`{ "success": bool, "code": "snake_case_code", "message": "Human readable", "data": {...} | null }`.
Failure responses carry `errors` instead of `data`. Laravel validation failures are turned into a
422 `validation_error` envelope by `app/Exceptions/Handler.php`, which is already the project-wide
behaviour, so I did not add per-endpoint validation handling.

All four endpoints sit inside the `auth:sanctum` group, so all four need an
`Authorization: Bearer <token>` header. All paths below are relative to the `/api` prefix that
Laravel adds to the whole api route file.

### 1. GET `/api/owner/gym/reviews`

The owner dashboard list. The gym is resolved from the authenticated user via `$request->user()->gym`,
copied exactly from `GymMemberController` and `Owner\BookingController` — there is no gym id in the
URL, so an owner can only ever read their own gym's reviews.

Query string: `page` (optional, defaults to 1). Fifteen reviews per page, newest first.

Success is 200 with code `reviews_fetched`:

```json
{
  "success": true,
  "code": "reviews_fetched",
  "message": "Reviews fetched.",
  "data": {
    "reviews": [
      {
        "id": 12,
        "rating": 5,
        "comment": "Great gym, smooth check-in.",
        "owner_reply": "Thanks! See you next time.",
        "replied_at": "2026-12-09T11:20:00+00:00",
        "booking_ref": "GP-2025-4923",
        "created_at": "2026-12-08T09:05:00+00:00",
        "reviewer_name": "Arjun Sharma",
        "reviewer_city": "Bangalore",
        "reviewer_avatar_url": "https://api.example.com/storage/avatars/abc.jpg"
      }
    ],
    "pagination": { "current_page": 1, "last_page": 3, "per_page": 15, "total": 42 }
  }
}
```

`comment`, `owner_reply`, `replied_at`, `booking_ref`, `reviewer_city` and `reviewer_avatar_url`
can all be `null`. `reviewer_name` falls back to the string `"Member"` if the user row has somehow
gone, so the page never renders an empty name.

If the logged-in user has no gym, the response is 400 with code `gym_not_found`.

### 2. GET `/api/owner/gym/reviews/summary`

The dashboard header numbers. No request body, no query string.

Success is 200 with code `review_summary_fetched`:

```json
{
  "success": true,
  "code": "review_summary_fetched",
  "message": "Review summary fetched.",
  "data": {
    "average_rating": 4.8,
    "total_reviews": 42,
    "counts": { "1": 0, "2": 1, "3": 2, "4": 8, "5": 31 }
  }
}
```

`average_rating` is rounded to one decimal, and is `null` when there are no reviews at all (never
`0`, because zero stars would read as a terrible gym rather than as "no data"). `counts` always
contains all five keys, including the zeros, so the frontend can draw five bars without guessing.

This is one database query. It is a `GROUP BY rating` with a `COUNT(*)`, and both the total and the
average are then worked out from those five numbers in PHP. There is no second query, and certainly
not five.

If the logged-in user has no gym, the response is 400 with code `gym_not_found`.

### 3. POST `/api/owner/gym/reviews/{reviewId}/reply`

The owner's public reply to one review. `{reviewId}` is constrained to numbers.

Request body (JSON): `{ "owner_reply": "Thanks for visiting!" }`. The field is required, must be a
string, and is capped at 1000 characters.

On success the endpoint writes `owner_reply` and sets `replied_at` to now, then returns 200 with
code `reply_saved` and the full updated review in `data.review`, in exactly the same shape as one
entry of the list endpoint. The frontend swaps that object straight into its local state.

Failure cases:

- 422 `validation_error` — missing or oversized `owner_reply`.
- 400 `gym_not_found` — the logged-in user has no gym.
- 400 `review_not_found` — no review with that id.
- 403 `not_your_review` — the review exists but belongs to another gym. The ownership check happens
  before any write, so a cross-gym call cannot modify anything.

The 403 is built inline in a small private `forbidden()` helper inside the controller rather than
added to `App\Helpers\ApiResponse`, because `ApiResponse` has no `forbidden()` method and that file
is shared with other agents working in this worktree. The envelope shape is identical to the rest.
If you would rather have it centrally, moving that helper into `ApiResponse` later is a two-line
change.

### 4. POST `/api/reviews`

A traveller posts a review. Still inside `auth:sanctum`, so the reviewer is the logged-in user.

Request body (JSON):

```json
{ "gym_id": 7, "rating": 5, "comment": "Great gym.", "booking_id": 41 }
```

`gym_id` is required and must exist in `gyms`. `rating` is required, an integer, 1 to 5. `comment`
is optional, a string, up to 1000 characters. `booking_id` is optional.

The permission rule: the user must have a booking at that gym with `status = 'paid'`. If
`booking_id` is sent, that exact booking must belong to this user, at this gym, and be paid.
If `booking_id` is left out, the controller takes the user's most recent paid booking at that gym.

Success is 201 with code `review_created` and the created review in `data.review`, in the same shape
as a list entry.

Failure cases:

- 422 `validation_error` — bad or missing fields.
- 403 `no_paid_booking` — no paid booking at that gym (this also covers a user trying to review a
  gym they never visited, and an owner trying to review their own gym).
- 409 `already_reviewed` — that booking already has a review.

## The line to add to `routes/api.php`

Add this single line **inside** the existing `Route::middleware('auth:sanctum')->group(function () { ... })`
block — anywhere inside it works, but just after the `owner/gym/bookings` prefix group (around line
113) keeps the owner routes together:

```php
    require __DIR__ . '/reviews.php';
```

No `use` statement is needed in `routes/api.php`: `routes/reviews.php` imports
`App\Http\Controllers\Api\ReviewController` itself.

Do not wrap the `require` in another middleware group. The routes in `routes/reviews.php` carry no
middleware of their own on purpose, because they inherit `auth:sanctum` from the group they are
required into. If that file is ever required from outside the group, all four endpoints become
public, which would let anyone read a gym's reviews list and reply as the owner.

After adding the line, `php artisan route:list` should show
`GET api/owner/gym/reviews`, `GET api/owner/gym/reviews/summary`,
`POST api/owner/gym/reviews/{reviewId}/reply` and `POST api/reviews`.

## The frontend page

`app/dashboard/reviews/page.tsx` loads the first page of reviews and the summary together in one
`Promise.all` on mount, then renders one of four things:

1. **Loading** — a plain "Loading your reviews…" block while the two requests are in flight.
2. **Error** — if either request fails, the page shows the API's own `message` (or a generic
   fallback) and a "Try again" button that re-runs both requests. On failure the page clears its
   state to empty; it never falls back to invented reviews, and the header rating pill disappears
   rather than showing a made-up number.
3. **Empty** — when `total_reviews` is 0, the page shows "No reviews yet." with a line explaining
   that travellers can review after their pass is paid. A brand-new gym therefore looks deliberate,
   not broken.
4. **The real list** — the rating hero (average, star bars from the real per-star counts, and a
   "Rated 4★ or better" tile computed from those same counts), the filter chips, and the review
   cards.

Other details worth knowing:

- Dates come from the API as ISO strings and the page turns them into "Today", "Yesterday",
  "N days ago" or a plain date locally.
- The meta line under a reviewer's name is built only from fields that actually exist — the home
  city and the booking reference — so a reviewer with neither simply has no meta line, instead of
  the old invented "Traveled from Bangalore · Per Day Pass".
- The avatar shows the real `reviewer_avatar_url` when there is one, and otherwise the first letter
  of the reviewer's name. The old hardcoded emoji faces are gone.
- The reply box posts to the reply endpoint, disables the button while saving, shows the API error
  inline if the post fails, and replaces the card's data with whatever the API returns.
- Pagination is a "Load more reviews" button that appends the next page. It only appears when
  `current_page < last_page`.
- The filter chips filter the reviews already loaded in the browser, not the server. With fifteen
  per page that is fine for a normal gym, but see the risks section.

Deliberately removed from the page, because there is no real data behind them: the "New (Unread)"
filter and the NEW badge (there is no read-tracking column, so "unread" would have been invented —
it is replaced with a "Last 7 Days" filter computed from `created_at`), the "Report" button (there
is no report endpoint), the "Platform average 4.3 ★" tile (nothing in the database knows the
platform average), and the gym name in the subtitle, which now reads "What travellers said about
your gym" because the summary endpoint does not return a gym name.

The "Would recommend 91%" tile became "Rated 4★ or better", computed as the share of 4- and 5-star
reviews out of the real total. That is derived from real data, not invented, but note that it is my
reading of what that tile was trying to say — if you want a literal "would recommend" figure, that
needs a new question on the review form and a new column.

## What I verified, and how

- Every new or changed PHP file passes `php -l` (PHP's own syntax check): the controller, the model,
  the migration, `routes/reviews.php`, and the edited `app/Models/Gym.php`.
- I read `GymMemberController`, `Owner\BookingController`, `ProfileController`, `ApiResponse`,
  `Handler`, the `Booking`, `Gym` and `User` models, the bookings migration and the full
  `routes/api.php`, and copied the existing patterns rather than inventing new ones: owner gym
  resolution via `$request->user()->gym`, the `ApiResponse` envelope, the `getSchemeAndHttpHost() .
  Storage::url(...)` avatar URL rule, and the comment style used in the `gym_images` migration.
- I confirmed every CSS class the rewritten page uses actually exists in `C:\frontend\app\globals.css`
  (`rating-hero`, `rating-bar__*`, `review-card*`, `review-reply*`, `chip`, `panel`, `empty`,
  `field__input`, `stat-tile*`, `pill--yellow`, the `mt-*` and `mb-*` helpers). One class the old
  page used, `commission-tile`, is **not** defined anywhere in the stylesheet — the old page was
  rendering an unstyled box. I switched that tile to the existing `stat-tile` classes.
- `npx next build` in `C:\frontend` passed: "Compiled successfully in 33.1s", the TypeScript step ran
  clean, and `/dashboard/reviews` appears in the route list. The build had to wait for another
  agent's build lock on `.next` to clear first; I waited for it rather than deleting the lock. The
  only warning in the output is the pre-existing "middleware file convention is deprecated" notice,
  which has nothing to do with this change.

## What I could NOT verify

- **Nothing was run against a database, and no `php artisan` command was run at all.** This worktree
  has no `vendor/` directory. So the migration has never been executed, the table has never been
  created, and not one of the four endpoints has ever been called. The SQL Laravel will generate from
  my `Schema::create` is unverified in practice; I am relying on it matching the existing migrations
  in this repo, which it does structurally.
- In particular, the unique index on a nullable `booking_id` combined with the foreign key on the
  same column is the one piece of the migration I would watch when you run `php artisan migrate`.
  The behaviour I am relying on (MySQL permitting several `NULL`s in a unique index, and reusing the
  unique index to satisfy the foreign key) is standard MySQL, but it is untested here.
- The exact SQL of the grouped summary query (`selectRaw('rating, COUNT(*) as total')` with
  `groupBy('rating')`) has not been run, so I have not seen its `EXPLAIN` output. It filters on
  `gym_id`, which is the leading column of the composite index, so it should be an index range scan,
  not a full table scan.
- Whether `routes/reviews.php` loads correctly is unverified, because wiring it into
  `routes/api.php` is your step and `php artisan route:list` cannot run here.
- No review rows exist anywhere, so I have never seen the page render a populated list. The empty
  state is the only state a run against today's database can actually produce.

## Assumptions I made

- The owner's gym is reached through `$request->user()->gym`, with no extra role check, because
  that is what every other `owner/gym/...` controller in this repo does. A traveller calling an
  owner endpoint has no gym and gets the 400 `gym_not_found` response.
- The controller lives at `app/Http/Controllers/Api/ReviewController.php`, as specified, even though
  the other owner-scoped controllers sit in `app/Http/Controllers/Api/Owner/`. This one serves both
  the owner and the traveller, so the shared namespace is defensible, but it is worth knowing it
  breaks the local convention.
- Validation is done with inline `$request->validate()` rules rather than new FormRequest classes.
  The repo uses FormRequests for the bigger owner forms, so if you prefer that for consistency,
  these rules are small and easy to move.
- Fifteen reviews per page. Nothing in the brief fixed a number.
- `reviewer_city` comes from the existing `users.home_city` column.
- A review is never deleted or edited by anyone; there is no `update` or `destroy`. Nothing asked
  for them.

## Deliberately left out

- No traveller-facing UI for writing a review. The `store` endpoint exists and is ready, but no page
  in `C:\frontend` calls it yet, so in practice reviews can only arrive via a direct API call until
  someone builds that form. This is the biggest functional gap: the owner dashboard is now honest,
  but the pipeline that fills it with reviews has no front door.
- No public reviews list on the gym detail page. `GET /gyms/{id}` is untouched, so a traveller
  browsing a gym still sees no reviews.
- No notification to the owner when a review arrives, and none to the traveller when the owner
  replies.
- No report/flag feature, no review moderation, no profanity filter.
- No `Review` factory or seeder, and no tests. Writing a seeder felt too close to the "never modify
  data" rule to risk, and there is no database here to test against.

## Open risks

- **The migration is unrun.** Until you run `php artisan migrate`, every one of these endpoints
  returns a 500 (`server_error`), because the `reviews` table does not exist. The frontend handles
  that correctly — it shows the error state with a "Try again" button — but an owner opening the
  Reviews page before the migration lands sees an error rather than the empty state. If you would
  rather they saw nothing alarming, run the migration before deploying the frontend.
- **Order of deployment matters.** The frontend page is now useless without the backend routes
  wired in. Add the `require` line to `routes/api.php` and run the migration before (or with) the
  frontend deploy.
- **Client-side filtering only covers loaded pages.** The filter chips filter the reviews currently
  in the browser. A gym with 200 reviews that clicks "3 Stars & Below" sees only the low-star
  reviews from the fifteen on screen, not all of them. Fixing it properly means a `rating` filter
  query parameter on the index endpoint; I left it out to keep this change small, and the index is
  already shaped to support adding it.
- **`replied_at` is written but never shown.** The API returns it and the page ignores it. Harmless,
  but it is dead weight on the page's side until someone displays "replied 2 days ago".
- **A deleted booking orphans its review's `booking_ref`.** The foreign key is `nullOnDelete`, so
  the review survives but loses the booking reference, and the card's "Verified booking" line
  silently disappears. That was a deliberate choice (keeping the review is better than losing it),
  but it does mean the "verified" claim can quietly stop appearing.
- **One booking, one review, forever.** The unique index means a traveller who reviews a gym cannot
  review it again on a later visit using that same booking, which is correct, but it also means
  there is no way to correct a review. If editing is ever wanted, it needs an `update` endpoint
  rather than a second row.
- **Shared files in this worktree.** Another agent is working in the same worktree (I can see
  `app/Http/Controllers/Api/PayoutController.php` and `routes/payouts.php` as untracked files). My
  only edit to a shared file is the one added `reviews()` method in `app/Models/Gym.php`. If both of
  us added a relation there, double-check that file before committing.

## 2026-12-11 — open reviews

Reviews are now open the way Google reviews are: any logged-in user can review any gym, once per
gym, booking or no booking, and anybody at all can read a gym's reviews without logging in. This
section covers that second round of work. Everything above it still describes the owner dashboard
side, which is unchanged except where noted.

### Files changed

Backend, all under `C:\xampp\htdocs\Gym\gym-website`:

- `database/migrations/2026_12_11_000000_make_reviews_one_per_user_per_gym.php` — **new.** Deletes
  duplicate reviews, retires the old unique index on `booking_id`, and adds `UNIQUE (gym_id, user_id)`.
  **Not run.** See the migration section below, it deletes rows.
- `app/Http/Controllers/Api/ReviewController.php` — `store()` rewritten (no booking requirement),
  `update()` added, `publicIndex()` added, and four private helpers added: `ratingSummary()`,
  `myReviewFor()`, `findBookingIdFor()` and `formatPublic()`. The owner's `summary()` now calls the
  shared `ratingSummary()` helper instead of holding its own copy of that arithmetic; its response is
  byte-for-byte what it was before. `index()` and `reply()` are untouched.
- `app/Http/Controllers/GymController.php` — `show()` gained `withCount('reviews')` and
  `withAvg('reviews', 'rating')`, and two new fields in the payload: `average_rating` and
  `reviews_count`. Nothing was removed.
- `app/Http/Controllers/Api/NearbyGymController.php` — same two query methods and the same two new
  fields on every gym in the list.
- `routes/reviews_v2.php` — **new, temporary.** Three route definitions with a header comment saying
  exactly which ones are public and which must sit inside the `auth:sanctum` group. `routes/api.php`
  was not touched, as instructed.

Frontend, all under `C:\frontend`:

- `components/GymReviews.tsx` — **new.** The whole reviews pane: the average and star bars, the
  list, the write/edit form, and the logged-out prompt. It fetches its own data and keeps it in
  local component state. No redux slice was added and the store root was not touched.
- `components/GymDetails.tsx` — the "reviews" tab is back. Four small edits: the `GymReviews`
  import, `"reviews"` added to `TabType`, a third tab button, and the pane itself replacing the
  comment block that explained why the tab had been removed. Separately, a rating pill now sits
  beside the gym address; clicking it opens the reviews tab.
- `utils/Interface/Interface.ts` — two optional fields added to the `Gym` type,
  `average_rating?: number | null` and `reviews_count?: number`, with a comment saying why they are
  optional (a gym object that redux-persist stored before these fields existed rehydrates without
  them, so the page checks before using them).

### Where the routes go in `routes/api.php`

`routes/reviews_v2.php` holds the three definitions and repeats this in its own header comment,
because getting it wrong is a security hole rather than a cosmetic slip.

In the **public** section, next to the existing `Route::get('/gyms/{id}', ...)` line and **outside**
`Route::middleware('auth:sanctum')->group(...)`:

```php
Route::get('/gyms/{gymId}/reviews', [ReviewController::class, 'publicIndex'])
    ->whereNumber('gymId');
```

**Inside** the `auth:sanctum` group, where `Route::post('reviews', ...)` already sits:

```php
Route::post('reviews', [ReviewController::class, 'store']);

Route::put('reviews/{reviewId}', [ReviewController::class, 'update'])
    ->whereNumber('reviewId');
```

The `POST` line is the one already in `api.php`. It does not change — it is listed only so nobody
ends up with the route declared twice. The `PUT` is new. If either of those two ever lands outside
the auth group, anyone on the internet could write reviews as nobody and rewrite anybody else's
review, so that placement is the whole access-control story for this feature.

`App\Http\Controllers\Api\ReviewController` is already imported at the top of `api.php`, so no new
`use` statement is needed.

### API contract

The envelope is the project's usual one:
`{ "success": bool, "code": "...", "message": "...", "data": {...} | null }`. Validation failures
come back as 422 `validation_error` from `app/Exceptions/Handler.php`, which is project-wide
behaviour.

#### GET `/api/gyms/{gymId}/reviews` — public, no auth

The hot endpoint: this is what every visitor on a gym page hits. A token is optional; when one is
sent, the response carries an extra `my_review` block.

Query string: `page` (optional, default 1). Fifteen per page, newest first.

200, code `gym_reviews_fetched`:

```json
{
  "success": true,
  "code": "gym_reviews_fetched",
  "message": "Reviews fetched.",
  "data": {
    "reviews": [
      {
        "id": 12,
        "rating": 5,
        "comment": "Great gym, smooth check-in.",
        "owner_reply": "Thanks! See you next time.",
        "created_at": "2026-12-08T09:05:00+00:00",
        "reviewer_name": "Arjun Sharma",
        "reviewer_avatar_url": "https://api.example.com/storage/avatars/abc.jpg"
      }
    ],
    "pagination": { "current_page": 1, "last_page": 2, "per_page": 15, "total": 18 },
    "summary": {
      "average_rating": 4.3,
      "total_reviews": 18,
      "counts": { "1": 0, "2": 1, "3": 2, "4": 6, "5": 9 }
    },
    "my_review": null
  }
}
```

Those seven fields are the entire per-review payload, and that is deliberate. A reviewer's phone
number and email address sit on the same `users` row as their name, and this endpoint needs no
token, so the response is hand-built in a dedicated `formatPublic()` method and nothing else leaves
the server: no email, no phone, no user id, no booking reference, no home city. This is the same
discipline `GET /gyms/{id}` already follows when it withholds `qr_token` and `upi_id`. The owner's
own dashboard endpoint still sends the reviewer's city and booking reference, but that one is behind
`auth:sanctum` and scoped to the owner's own gym.

`average_rating` is `null`, never `0`, when a gym has no reviews. `my_review` is `null` for a
visitor who is logged out or who has not reviewed this gym, and otherwise the caller's own review in
the same shape as a list entry — it is there so the edit form can prefill without the page having to
page through the list hunting for it.

A gym id that does not exist, or a gym whose status is not `active`, gets 400 `gym_not_found`.

#### POST `/api/reviews` — auth required

Body: `{ "gym_id": 7, "rating": 5, "comment": "Great gym.", "booking_id": 41 }`. `gym_id` required
and must exist, `rating` required 1 to 5, `comment` optional up to 1000 characters, `booking_id`
optional.

**The paid-booking requirement is gone.** Any authenticated user may review any gym. The old 403
`no_paid_booking` response no longer exists anywhere in the codebase.

`booking_id` no longer gates anything; it is only recorded as context for the owner. When the caller
sends one, it is used only if that booking belongs to this user and this gym; otherwise it is
ignored. When the caller sends none, the controller attaches their most recent *paid* booking at
that gym if they have one, and `null` if they do not.

201, code `review_created`, with the created review under `data.review` in the owner-side shape
(which includes `reviewer_city` and `booking_ref` — this response goes to the author of the review,
about themselves, so there is nothing to withhold).

Failures: 422 `validation_error`; 409 `already_reviewed` when this user already has a review for
this gym, with the message "You have already reviewed this gym. Edit that review instead."

#### PUT `/api/reviews/{reviewId}` — auth required

Body: `{ "rating": 4, "comment": "Updated thoughts." }`. `rating` required 1 to 5, `comment`
optional up to 1000 characters. This is a full replace of those two fields: sending no `comment`
clears the comment.

The owner's reply and `replied_at` are deliberately left alone. Editing your review does not wipe
the gym's answer to it.

200, code `review_updated`, with the updated review under `data.review`.

Failures: 422 `validation_error`; 400 `review_not_found`; 403 `not_your_review` when the review
belongs to somebody else. The ownership check runs before any write, and both ids are cast to `int`
first, because the database driver can hand `user_id` back as a string and a strict comparison of
`"2"` against `2` would lock a user out of their own review.

There is no delete endpoint. That was out of scope.

#### The two gym payloads

`GET /api/gyms/{id}` (public) and `GET /api/gyms/nearby` both gained the same two fields:

- `average_rating` — the mean rating rounded to one decimal, e.g. `4.3`, and `null` when the gym has
  no reviews.
- `reviews_count` — an integer, `0` when the gym has no reviews.

Both come from `withCount('reviews')` and `withAvg('reviews', 'rating')`, which add two subqueries
to the query that was already running. No extra round trip, no N+1, and both subqueries filter on
`gym_id`, which is the leading column of the reviews table's `(gym_id, created_at)` index. Nothing
was removed from either payload.

### What the migration deletes — read this before running it

`database/migrations/2026_12_11_000000_make_reviews_one_per_user_per_gym.php` **deletes rows. It is
destructive and it cannot be undone.** Its `down()` restores the indexes but cannot bring deleted
reviews back.

It does three things in this order, and the order matters:

1. **Dedupe.** It finds every `(gym_id, user_id)` pair that has more than one review, keeps the
   newest one by `created_at` (highest `id` breaking a tie), and deletes every other review by that
   user for that gym — rating, comment, and any owner reply sitting on it. Pairs with a single
   review are never touched, so on a database where every user already has at most one review per
   gym it deletes nothing. It prints one line per pair it touches, naming the review kept and how
   many were deleted, so whoever runs it has a record.
2. **Retires the old `UNIQUE` index on `booking_id`.** It first adds a plain index on `booking_id`
   and only then drops the unique one. MySQL refuses to drop an index a foreign key depends on, and
   `booking_id` has a foreign key to `bookings`; leaving a plain index behind keeps that constraint
   satisfied, so the foreign key itself never has to be dropped and recreated. The old unique index
   has to go because a review no longer needs a booking at all — most rows will hold `NULL` there —
   and one user may book the same gym several times.
3. **Adds `UNIQUE (gym_id, user_id)`**, so the one-review-per-user-per-gym rule is enforced by the
   database and not only by the controller.

On the **current local data** this deletes exactly **4 rows**, taking the table from 18 to 14:
gym 1 / user 2 drops from 2 reviews to 1, and gym 4 / user 2 drops from 4 to 1. Those numbers are
not written into the migration — it computes the duplicates itself, so it behaves correctly on the
server (where the table is empty today) and in any other environment.

The dedupe runs as plain query-builder code rather than one clever SQL statement, so it reads in one
pass and works identically on MySQL and SQLite.

### What I verified, and how

- `php -l` passes on every PHP file I touched: the new migration, `ReviewController.php`,
  `GymController.php`, `NearbyGymController.php` and `routes/reviews_v2.php`.
- `npx next build` in `C:\frontend` passes — compiled successfully, the TypeScript step ran clean,
  and all 18 routes still build. It took two attempts because another agent held the `.next` build
  lock; I waited for the lock rather than deleting it.
- I confirmed that `GymController@show` already uses `auth('sanctum')->user()` on a route with no
  auth middleware, which is the same optional-auth trick `myReviewFor()` relies on for `my_review`.
- I re-read my own `publicIndex()` and `formatPublic()` specifically to check that no field reaching
  the public response can carry a phone number or an email address. `formatPublic()` names its seven
  fields explicitly and never touches `$reviewer->phone` or `$reviewer->email`.
- I checked that every CSS class `GymReviews.tsx` uses already exists in `C:\frontend\app\globals.css`
  (`rating-hero`, `rating-bar__*`, `review-card*`, `review-reply*`, `callout`, `empty`,
  `field__input`, `t-label`, the `mt-*`/`mb-*` helpers) and that `--border-2` and `--yellow` are
  defined. The login link in the reviews pane uses `--brand-link`, not flat brand chartreuse, since
  it sits on a near-white panel.
- I grepped the frontend for anything still expecting the old `no_paid_booking` response. Nothing
  references it.

### What I could NOT verify

- **The migration has not been run, and no database was written to in any way.** No `php artisan`
  command was run at all. So the `UNIQUE (gym_id, user_id)` index does not exist yet anywhere, the
  dedupe has never executed, and the 4-row figure above is the coordinator's count from the local
  data rather than something I measured myself.
- Because that index does not exist, the 409 `already_reviewed` path is the only thing standing
  between a double review and a database error today. Until the migration runs, two requests racing
  each other could both pass the check and both insert.
- **No endpoint was called.** Not the public list, not the store, not the update. The response shapes
  above are read off the code, not off a live response.
- The `withCount`/`withAvg` additions to the nearby query were not run either. That query already
  used `selectRaw("*, ... AS distance_km")` with a `HAVING` on the alias; the two subqueries are
  appended to that same select list, which is ordinary Laravel behaviour, but I have not seen the
  generated SQL execute or its `EXPLAIN` output.
- `routes/reviews_v2.php` has never been loaded by Laravel, since wiring it into `api.php` is
  somebody else's step and `php artisan route:list` cannot run here.
- The reviews pane has never been seen rendering real reviews in a browser. The build type-checks it;
  nothing has exercised it against the live API.

### Assumptions

- A review of a gym whose `status` is not `active` is not readable: `publicIndex()` filters on
  `status = 'active'`, matching `GymController@show` and `plans()`.
- Editing is a full replace of `rating` and `comment`, not a patch. Sending a `PUT` with no
  `comment` clears the comment.
- An owner can review their own gym. Nothing in the brief forbade it, and the booking gate that
  used to make it impossible is gone. If that is unwanted it is a three-line guard in `store()`.
- Fifteen reviews per page on the public endpoint, the same as the owner dashboard.
- The star rating in the write form defaults to 5 for a new review, and to the user's existing
  rating when editing.
- The rating pill next to the gym name reads `average_rating` straight off the gym payload and
  renders nothing at all unless that value is a number, which covers both a gym with no reviews and
  a gym object rehydrated from redux-persist before these fields existed.
- The reviews pane fetches only when the visitor opens the Reviews tab, so the gym page's first paint
  costs no extra request.

### Open risks

- **The migration is destructive and unrun.** It deletes reviews. On local data that is 4 rows.
  Nobody should run it on production without knowing that, and `down()` will not bring them back. A
  backup first is the obvious precaution.
- **Deployment order matters, and the window between steps is ugly.** The frontend now calls
  `GET /gyms/{id}/reviews` and `PUT /reviews/{id}`, neither of which exists until ALPHA wires
  `routes/reviews_v2.php` into `api.php`. Until then the Reviews tab shows its error state with a
  "Try again" button. It never shows invented reviews, but it does look broken, so wire the routes
  and deploy the backend before or with the frontend.
- **Reviews are now completely open, which is a spam surface.** There is no rate limit on
  `POST /api/reviews` beyond "one per user per gym", and signing up needs only a phone number and an
  OTP — and per the known-issues notes that OTP path has a bypass. Somebody who can mint accounts can
  mint one review per account per gym. A throttle middleware on that route is the cheap mitigation;
  I did not add one because it was not asked for and middleware changes touch shared files.
- **No moderation, and the public endpoint publishes whatever was typed.** A review's comment goes
  straight out to every visitor with no profanity filter, no reporting, and no way for an owner or an
  admin to take one down. The owner can only reply. React escapes the text when rendering, so this is
  a content problem rather than an injection one.
- **Reviewer names are public.** They always were on the owner dashboard, but this endpoint puts a
  user's display name in front of the whole internet next to a gym and a date. That is how Google
  reviews work, so it is presumably intended, but it is worth a conscious decision rather than a
  side effect. Nothing else about the user is exposed.
- **`average_rating` can disagree with the reviews list for a moment.** The gym payload computes it
  with `withAvg` at the time the gym page loads, while the reviews pane recomputes its own summary
  when the tab opens. Post a review and the pill beside the gym name keeps the old figure until the
  page is reloaded. Harmless, but it looks like a bug if you are staring at it.
- **The race before the index exists**, described above: until the migration runs, two simultaneous
  posts from the same user for the same gym can both succeed.
- **`utils/Interface/Interface.ts` is a shared file.** My change there is two optional fields added
  to the `Gym` type. If another agent edited the same type in this window, check that file before
  committing.
