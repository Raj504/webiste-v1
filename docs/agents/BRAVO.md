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
