# GymPass India — Project README
> Last updated: 2026-08-16
> For coding agents, new contributors, and handoff reference.

---

## What is GymPass?

GymPass.in is a gym day-pass marketplace for travelers in India. Travelers can book a gym for 1 day, 3 days, 7 days, or monthly — pay via UPI/Razorpay — and walk in with their booking reference. No long-term commitment, no awkward cash negotiations.

**Core idea:** A traveler in Rishikesh for 5 days shouldn't have to pay a full month's gym fee. GymPass lets gym owners list flexible plans, and travelers book exactly what they need.

**Business model:** GymPass collects full payment from travelers via Razorpay, keeps 10% commission, and manually pays the remaining 90% to gym owners via UPI every 3–5 days. A gym-owner side ("Members") tool also lets owners track their own regular/local members, not just day-pass travelers — see [Gym Members](#gym-members-owner-crm) below.

---

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Backend | Laravel 9 (mid-upgrade from 8; plan is 8→9→10→11→12→13, one hop at a time — see [Laravel Version](#laravel-version--upgrade-status)) |
| PHP | 8.2 (locally and target for prod — previously 7.4) |
| Auth | Laravel Sanctum (token-based) |
| Database | MySQL, hosted on Webeyesoft |
| Frontend | Next.js/React (real app, FE team) + Blade templates (UI reference / some pages fully wired — see [Frontend](#frontend)) |
| Payments | Razorpay — checkout + webhook safety net |
| OTP | Travelers: MSG91 — **not bought yet**, so the code only goes to the log. Owners: email OTP over SMTP, which is live. Dev bypass: OTP `0000` always works in non-production, on both channels. |
| Hosting | Webeyesoft (`gym.theswarmneeds.in`) — moved off Hostinger |
| Deploy | GitHub Actions → SSH → `git pull` + `composer install` (no rsync) |
| Domain | gym.theswarmneeds.in |

---

## Repository Structure

```
gym-website/                  ← Laravel project root
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/
│   │   │   │   ├── Auth/
│   │   │   │   │   ├── AuthController.php        ← OTP send, verify, register
│   │   │   │   │   └── LoginController.php       ← login, logout, me
│   │   │   │   ├── Owner/
│   │   │   │   │   ├── GymAmenityController.php  ← amenities CRUD
│   │   │   │   │   ├── GymPlanController.php     ← pricing plans CRUD
│   │   │   │   │   └── GymMemberController.php   ← members CRUD + send-reminder
│   │   │   │   ├── BookingController.php         ← create order, verify payment
│   │   │   │   ├── RazorpayWebhookController.php ← backend safety net for payment activation
│   │   │   │   └── NearbyGymController.php       ← haversine gym search
│   │   │   ├── Api/Admin/ImpersonationController.php ← swaps the one-time code for an owner token
│   │   │   ├── Admin/                            ← internal admin panel (Raj only)
│   │   │   │   ├── SettlementController.php      ← payout tracking
│   │   │   │   ├── GymController.php             ← gym listings, pause / reactivate
│   │   │   │   ├── BookingController.php         ← read-only booking oversight
│   │   │   │   └── ImpersonationController.php   ← "Log in as owner" + the access log
│   │   │   └── GymController.php                 ← show, update, operating hours
│   │   ├── Middleware/
│   │   │   ├── AdminAuth.php                     ← gates /admin/* on a signed-in session
│   │   │   └── ImpersonationGuard.php            ← time limit + read-only for "Log in as owner" tokens
│   │   └── Requests/Owner/
│   │       ├── CreateGymPlanRequest.php / UpdateGymPlanRequest.php
│   │       ├── SyncAmenitiesRequest.php / AddCustomAmenityRequest.php
│   │       └── AddGymMemberRequest.php / UpdateGymMemberRequest.php
│   ├── Models/
│   │   ├── User.php, Gym.php, GymPlan.php, GymOperatingHour.php, Amenity.php
│   │   ├── Booking.php, Settlement.php, GymMember.php, OtpCode.php
│   ├── Services/
│   │   ├── BookingService.php                    ← createOrder / verifyAndActivate / activateFromWebhook
│   │   ├── RazorpayService.php                   ← order create, signature + webhook verify, commission split
│   │   ├── GymMemberService.php                  ← addOrRenew / syncFromBooking (dedup by phone per gym)
│   │   └── Auth/
│   │       ├── OtpService.php, TempTokenService.php, RegisterService.php, LoginService.php
│   └── Mail/
│       └── MembershipReminderMail.php            ← owner-triggered renewal reminder email
├── database/migrations/        ← users, gyms, otp_codes, gym_plans, gym_operating_hours,
│                                   amenities(+pivot), bookings+settlements, gym_members
├── resources/views/
│   ├── admin/                                    ← internal admin panel (dark theme, shared.css)
│   │   ├── layout.blade.php                      ← shell every admin page extends
│   │   ├── partials/sidebar.blade.php            ← admin nav
│   │   ├── partials/pager.blade.php              ← pagination (Laravel's default is Tailwind-only)
│   │   ├── settlements.blade.php                 ← payout screen
│   │   ├── gyms/index.blade.php, gyms/show.blade.php
│   │   └── bookings/index.blade.php
│   ├── emails/membership-reminder.blade.php
│   └── *.blade.php                                ← owner dashboard UI references (see Frontend table)
├── routes/
│   ├── api.php                                    ← all `/api/*`, mostly `auth:sanctum`
│   ├── web.php                                    ← Blade page routes + `/admin/*` (admin.auth)
│   └── health.php                                 ← registered in RouteServiceProvider
└── .github/workflows/deploy.yml                   ← SSH deploy to Webeyesoft
```

**Note on `App\Services` namespacing:** `BookingService`, `RazorpayService`, and `GymMemberService` live directly under `app/Services/` (namespace `App\Services`). `OtpService`, `TempTokenService`, `RegisterService`, `LoginService` live under `app/Services/Auth/` (namespace `App\Services\Auth`). This split is intentional, not inconsistent — don't "fix" it by moving files without checking the declared namespace matches the folder (a past PSR-4 mismatch here caused a `composer install --no-dev` production outage; see [Known Issues](#known-issues--watch-out-for)).

---

## Database Tables

### `users`
| Column | Type | Notes |
|--------|------|-------|
| id | bigint | PK |
| role | enum | `traveler`, `owner` |
| phone | string | nullable, unique. Travelers always have one (it is their login). Owners may leave it blank — it is only a contact number. |
| name | string | |
| email | string | nullable, unique per role (`users_email_role_unique` on `(email, role)`). This is how owners log in. |
| home_city | string | nullable |
| created_at, updated_at, deleted_at | timestamps | soft deletes |

### `gyms`
| Column | Type | Notes |
|--------|------|-------|
| id | bigint | PK |
| user_id | FK → users | gym owner |
| name | string | |
| address_text | string | full address |
| lat | decimal | map coordinates |
| lng | decimal | map coordinates |
| mapbox_place_id | string | nullable |
| city | string | nullable |
| area | string | nullable |
| monthly_rate | int | base rate in ₹ |
| upi_id | string | nullable — for payouts |
| status | enum | `active`, `pending`, `inactive` |
| description | text | nullable |
| created_at, updated_at, deleted_at | timestamps | soft deletes |

Gym photos live in their own `gym_images` table (below), not in columns on `gyms`. A `videos` column described in older docs was never built.

### `gym_images`
| Column | Type | Notes |
|--------|------|-------|
| id | bigint | PK |
| gym_id | FK → gyms | cascade delete |
| path | string | path on the `public` disk, e.g. `gym-images/abc.jpg` — never a full URL |
| sort_order | smallint | lower shows first; position 0 is the cover photo |
| created_at, updated_at | timestamps | |

Indexed on `(gym_id, sort_order)` — every read is "this gym's photos, in order".

Which disk the files go to is `config/filesystems.gym_images`, set by `GYM_IMAGES_DISK` (default `public`). `GymImage::disk()` is the single place that reads it — the controller and the model both call it, so they cannot drift apart.

- **`public` (default)** — files land in `storage/app/public/gym-images`, so **`php artisan storage:link` must have been run on the server** or every photo 404s. `GymImage::url()` builds the browser URL with `asset()`, which follows the host of the incoming request; `Storage::url()` would hand back a stale `APP_URL` instead.
- **`r2`** — Cloudflare R2, configured by `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_ENDPOINT` and `R2_PUBLIC_URL`. Needs `league/flysystem-aws-s3-v3` (already in `composer.json`). URLs come from the disk's configured `url`.

Two R2 quirks are baked into `config/filesystems.php` and must not be "fixed":

- The `r2` disk has **no `visibility` key**. R2 ignores the `x-amz-acl` header and answers `NotImplemented`, so asking for public visibility makes every upload fail. Make the *bucket* public in the Cloudflare dashboard instead.
- `region` is the literal string `auto`. R2 has no regions.

Verify a setup with `php artisan gym:check-r2`. It writes one test file, reads it back, loads it over the public URL a browser would use, then deletes it. Run it after filling in `.env` and again on the server after a deploy — it reports which of the five settings are set (never their values), and catches the common case where uploads succeed but photos 404 because the bucket's public access was never switched on.

Switching disks only affects new uploads. The database stores a path, never a URL, so moving to R2 means copying the existing files to the same paths inside the bucket — no database change.

A gym keeps at most `GymImage::MAX_PER_GYM` (8) photos. Both `GET /gyms/{id}` and `GET /gyms/nearby` return a `photos` array of URLs, cover photo first, empty when the owner has not uploaded any.

### `gym_plans`
| Column | Type | Notes |
|--------|------|-------|
| id | bigint | PK |
| gym_id | FK → gyms | |
| name | string | auto-generated e.g. "3 Day Pass" |
| duration | int | e.g. 1, 3, 7 |
| unit | enum | `day`, `month` |
| price | int | in ₹ |
| is_default | boolean | true = seeded at registration, cannot be deleted |
| is_enabled | boolean | owner can toggle off |
| created_at, updated_at | timestamps | |

**Default plans seeded at registration:**
- 1 Day Pass → 10% of monthly_rate
- 3 Day Pass → 25% of monthly_rate
- 7 Day Pass → 50% of monthly_rate
- 1 Month Pass → 100% of monthly_rate

### `gym_operating_hours`
| Column | Type | Notes |
|--------|------|-------|
| id | bigint | PK |
| gym_id | FK → gyms | |
| day | string | `Monday`, `Tuesday` … `Sunday` |
| open_time | time | nullable (null = closed) |
| close_time | time | nullable |
| is_closed | boolean | |
| created_at, updated_at | timestamps | |

### `amenities` + `gym_amenity` (pivot)
Same as before — `amenities` has `name`, `icon`, `is_default` (12 seeded defaults); `gym_amenity` is a composite-key pivot (`gym_id`, `amenity_id`). AC + Lockers + Shower are pre-selected for all new gyms.

### `otp_codes`
| Column | Type | Notes |
|--------|------|-------|
| id | bigint | PK |
| phone | string | nullable, indexed. Set on traveler OTPs. |
| email | string | nullable, indexed. Set on owner OTPs. |
| code | string | |
| role | string | `traveler` or `owner` |
| expires_at | datetime | 15 min TTL |
| is_used | boolean | |
| attempts | int | max 5/hr rate limit |
| created_at, updated_at | timestamps | |

### `bookings`
| Column | Type | Notes |
|--------|------|-------|
| id | bigint | PK |
| user_id | FK → users | traveler |
| gym_id | FK → gyms | |
| gym_plan_id | FK → gym_plans | |
| booking_ref | string | unique e.g. `GP-2026-XK9F2A` |
| start_date | date | |
| end_date | date | calculated from plan duration |
| razorpay_order_id | string | nullable |
| razorpay_payment_id | string | nullable |
| razorpay_signature | string | nullable — not set when activated via webhook (see below) |
| amount | int | full amount paid in ₹ |
| status | enum | `pending`, `paid`, `cancelled`, `expired` |
| qr_code | string | nullable — unique token (V2 feature, stored but unused in V1 flow) |
| created_at, updated_at | timestamps | |

### `settlements`
| Column | Type | Notes |
|--------|------|-------|
| id | bigint | PK |
| booking_id | FK → bookings | |
| gym_id | FK → gyms | |
| gross_amount | int | what traveler paid e.g. ₹100 |
| commission_amount | int | GymPass keeps e.g. ₹10 |
| payout_amount | int | gym receives e.g. ₹90 |
| commission_pct | decimal | % at time of booking e.g. 10.00 |
| gym_upi_id | string | snapshot of UPI at booking time |
| payout_status | enum | `pending`, `paid` |
| paid_at | timestamp | nullable — when manually paid (via `/admin/settlements`) |
| razorpay_payout_id | string | nullable — for future automation |
| created_at, updated_at | timestamps | |

### `reviews`

| column | notes |
|---|---|
| `gym_id` | FK, the gym being reviewed |
| `user_id` | FK, who wrote it |
| `booking_id` | FK, nullable. Set when the reviewer had a booking, but **not** required — reviews are open |
| `rating` | 1-5 |
| `comment` | nullable text |
| `owner_reply` / `replied_at` | the gym owner's reply, nullable |

Indexes: `(gym_id, created_at)` for the listing queries, and **`UNIQUE (gym_id, user_id)`** — one
review per person per gym, the Google rule. `ReviewController@store` also checks for an existing
review and returns 409, but the index is what actually prevents a race between two concurrent
posts.

Migration `2026_12_11_000000_make_reviews_one_per_user_per_gym` introduced that constraint. It is
**destructive**: before adding the index it deletes duplicate reviews, keeping the newest per
(`gym_id`, `user_id`) pair, and `down()` cannot restore them. It also drops the old
`UNIQUE (booking_id)`, adding a plain index on `booking_id` first because that unique index is the
only one backing the foreign key. Note that `.github/workflows/deploy.yml` runs
`php artisan migrate --force` on every push to `main`, so this migration runs itself on deploy.
Back the table up before deploying it to an environment that holds real reviews.

### `gym_members` — owner CRM (new)
| Column | Type | Notes |
|--------|------|-------|
| id | bigint | PK |
| gym_id | FK → gyms | |
| user_id | FK → users, nullable | set when the member came from a booking (has a traveler account) |
| last_booking_id | FK → bookings, nullable | most recent day-pass tied to this member |
| name | string | |
| phone | string | de-dup key — see below |
| email | string | nullable — required to send a reminder |
| source | enum | `manual` (owner added them) or `booking` (came from a day-pass) — set once, never overwritten |
| start_date | date | latest membership/pass start |
| due_date | date | computed renewal/expiry date |
| plan_label | string | nullable — display label, e.g. "3 Months" or "7 Days Pass" |
| notes | text | nullable |
| last_reminder_sent_at | timestamp | nullable |
| created_at, updated_at | timestamps | |
| — | unique | `(gym_id, phone)` |

**Why the phone-based unique constraint matters:** a repeat traveler who books a new pass, or an owner re-adding/renewing an existing local member, updates the *same* row instead of creating a duplicate. `GymMemberService::syncFromBooking()` runs automatically on every paid booking (called from `BookingService::activate()`) and upserts on `(gym_id, phone)` — a manually-added local member who later books a pass keeps their original `source: manual`, they just get their `due_date` refreshed.

### `personal_access_tokens` (Sanctum)
Standard Sanctum table, no custom model — older docs claimed a custom `PersonalAccessToken` model existed to fix a PHP-7.4 abilities bug; that model does not exist in the current codebase. If you find you actually need one (e.g. hit an abilities-encoding bug), that's new work, not something to "restore."

---

## API Routes

Base URL: `https://gym.theswarmneeds.in/api`

### Public (no auth required)

```
GET  /health                         quick ping
GET  /health/full                    DB status + stats + all routes

POST /auth/send-otp                  send OTP to phone (travelers)
POST /auth/verify-otp                verify OTP → returns temp_token
POST /auth/register/traveler         register traveler using temp_token
POST /auth/login/send-otp            send OTP for login (travelers)
POST /auth/login                     verify OTP → returns access_token

POST /auth/owner/send-otp            send OTP to email (owners) — throttle:5,1
POST /auth/owner/verify-otp          verify emailed OTP → returns temp_token
POST /auth/register/owner            register owner + gym + default plans
POST /auth/owner/login/send-otp      send login OTP to email — throttle:5,1
POST /auth/owner/login               verify emailed OTP → returns access_token

GET  /gyms/nearby                    haversine search ?lat=&lng=&radius= (radius capped at 50km)
GET  /gyms/{id}/plans                get plans for a gym
GET  /gyms/{id}                      gym detail — public so travellers can read a
                                     listing before signing up. Response is built
                                     field by field in GymController::show(), NOT
                                     returned as the model: qr_token (the check-in
                                     secret) and upi_id (the owner's payout handle)
                                     must never go out on this route. `owner` and
                                     `upi_id` are added back only when the caller is
                                     that gym's own owner, because the owner Settings
                                     screen reads them from here.

GET  /gyms/featured                  homepage cards. Active gyms with their cheapest
                                     enabled plan, today's opening hours, up to three
                                     amenities, average_rating and reviews_count. A gym
                                     with no enabled plan returns price: null rather than
                                     a made-up day rate.
GET  /gyms/{id}/reviews              public review list, paginated, plus a star summary
                                     and my_review when the caller is signed in. Built
                                     field by field: only the reviewer's display name and
                                     avatar go out, never their phone or email.

POST /webhooks/razorpay              Razorpay server-to-server event (payment.captured) — see Payment Flow
```

### Protected — any authenticated user (`auth:sanctum`)

```
POST /auth/logout                    revoke token
GET  /auth/me                        current user info
PUT  /gyms/{id}                      update gym info
POST /gyms/{id}/operating-hours      save week schedule
GET  /gyms/{id}/operating-hours      read week schedule

GET  /bookings                       list my bookings
GET  /bookings/{id}                  booking detail + QR code
POST /bookings/create-order          step 1: create Razorpay order
POST /bookings/verify-payment        step 2: verify signature → activate booking

POST /reviews                        leave a review on any gym. No booking required —
                                     reviews are open, like Google. One review per user
                                     per gym, enforced by a unique index; a second
                                     attempt returns 409.
PUT  /reviews/{reviewId}             edit your own review. 403 for anyone else.
```

### Protected — owner-scoped (`auth:sanctum`, gym resolved from the token)

There's no `role:owner` route middleware — every owner endpoint below resolves `$request->user()->gym` inside the controller and 400s with `gym_not_found` if the authenticated user has none. Keep this pattern for new owner endpoints rather than adding a role middleware.

```
GET    /owner/gym/plans                       list all plans
POST   /owner/gym/plans                       create custom plan {duration, unit, price}
PUT    /owner/gym/plans/{planId}              update price or is_enabled
DELETE /owner/gym/plans/{planId}              delete custom plan (not defaults)

GET    /owner/gym/amenities                   all amenities + is_selected per gym
POST   /owner/gym/amenities/sync              save selection {amenity_ids: []}
POST   /owner/gym/amenities/custom            add new amenity to global list {name, icon}

GET    /owner/gym/images                    list this gym's photos + max_count
POST   /owner/gym/images                    upload photos, multipart images[] (JPG/PNG/WebP, 4MB each)
POST   /owner/gym/images/reorder            set display order {image_ids: []} — first id becomes the cover
DELETE /owner/gym/images/{imageId}          delete one photo (removes the file too)

GET    /owner/gym/members                     list members (manual + booking-sourced), soonest due first
POST   /owner/gym/members                     add member, or renew if phone already exists {name, phone, email?, start_date, duration_type, custom_days?, notes?}
PUT    /owner/gym/members/{memberId}          edit and/or renew
DELETE /owner/gym/members/{memberId}          remove
POST   /owner/gym/members/{memberId}/send-reminder   owner-triggered email reminder (needs member.email)

GET    /owner/gym/reviews                     this gym's reviews, newest first, paginated
GET    /owner/gym/reviews/summary             average rating, total, and a count per star
POST   /owner/gym/reviews/{reviewId}/reply    owner replies to one review (403 on another gym's)

GET    /owner/gym/payouts                     settlement history, paginated
GET    /owner/gym/payouts/summary             lifetime earnings, pending amount, commission, UPI id
```

### Admin impersonation (API, public)

```
POST /api/admin/impersonation/exchange        { code } -> owner token + "impersonation" block (throttle:10,1)
```

### Internal admin (web routes, session login via `admin.auth` — not Sanctum)

```
GET  /admin/gyms                              gym listings (filter ?status=active|paused)
GET  /admin/gyms/{gym}                        one listing in full — owner, location, pricing, photos, hours
POST /admin/gyms/{gym}/status                 pause a live gym, or put a paused one back
POST /admin/gyms/{gym}/impersonate            "Log in as owner": logs the visit, redirects to the website (throttle:10,1)
GET  /admin/impersonations                    the access log (filter ?gym_id=)

GET  /admin/bookings                          every booking, read-only
                                              (filter ?status= &gym_id= &from= &to= &q=)

GET  /admin/settlements                       payout tracking screen (filter ?status=pending|paid)
POST /admin/settlements/{settlement}/toggle-paid   flip a settlement between pending/paid
```

Sign in at **`/admin/login`** with `ADMIN_USERNAME`/`ADMIN_PASSWORD` from `.env`. Not a real user role — there is no admin role in this app; the credentials are checked once by `Admin\AuthController` and the answer is kept in the session, which `app/Http/Middleware/AdminAuth.php` then reads. Sign out from the sidebar button (`POST /admin/logout`).

```
GET  /admin/login                             sign-in page (outside the gate)
POST /admin/login                             check credentials (throttle:5,1)
POST /admin/logout                            invalidate the session
```

Rate limits are set per group, because these are web routes: they are **not** in the `api` middleware group, so `throttle:api` never reaches them and the middleware has no limit of its own. The login POST is `throttle:5,1` — five attempts a minute per IP, since a shared password with no account lockout is otherwise guessable as fast as the server answers. The gated pages are `throttle:60,1`.

---

## Auth Flow

Two flows, because the SMS provider is not bought yet. Travelers verify a phone
number (the code only reaches the log today). Gym owners verify an **email
address**, and that code goes out as a real email over the same SMTP as invoices.

```
Traveler signup:
1. POST /auth/send-otp           → OTP "sent" to phone (dev: always 0000)
2. POST /auth/verify-otp         → returns temp_token (15 min, single use)
3. POST /auth/register/traveler  → consumes temp_token → creates user → access_token

Traveler login:
1. POST /auth/login/send-otp     → OTP sent
2. POST /auth/login              → returns access_token

Owner signup:
1. POST /auth/owner/send-otp     → OTP emailed
2. POST /auth/owner/verify-otp   → returns temp_token (carries the email, not a phone)
3. POST /auth/register/owner     → consumes temp_token → creates user + gym → access_token
                                   phone is optional in this body

Owner login:
1. POST /auth/owner/login/send-otp → OTP emailed
2. POST /auth/owner/login          → returns access_token

All protected routes: Authorization: Bearer {access_token}
```

The old phone routes still accept owners, so anyone who signed up before this
change is not locked out. Retire them only once those accounts have an email.

`POST /auth/profile` **refuses** to change an owner's email, because that email
is their login and nothing re-verifies a new one. A proper "change your email"
flow (OTP to the new address) is still to build.

---

## Payment Flow (Razorpay)

```
1. Traveler selects plan → POST /bookings/create-order
   → creates pending booking in DB
   → creates Razorpay order
   → returns order_id + key_id to FE

2. FE opens Razorpay checkout (JS SDK)
   → traveler pays via UPI/card/netbanking

3. On payment success (client-side) → POST /bookings/verify-payment
   → verifies Razorpay checkout signature
   → activates booking (see below)

3b. Backend safety net → POST /webhooks/razorpay (called by Razorpay's servers, not the FE)
   → verifies the webhook signature (separate secret from checkout — RAZORPAY_WEBHOOK_SECRET)
   → on payment.captured, activates the booking the same way
   → covers the case where the traveler's browser never completes step 3 (closed tab, dropped
     connection) after Razorpay already captured the money

Activation (BookingService::activate(), shared by both paths, idempotent — whichever fires first wins):
   → marks booking paid, issues qr_code (unused in V1 UI)
   → creates settlement record (gross/commission/payout split)
   → syncs the traveler into gym_members (GymMemberService::syncFromBooking)
   → TODO: SMS/WhatsApp/email booking-confirmation notification (not built yet)

Money split: gross=₹100 → commission=₹10 (10%) → payout=₹90 to gym UPI
Manual payout tracked via /admin/settlements, transferred every 3–5 days via GPay/PhonePe
```

---

## Gym Members (owner CRM)

Lets a gym owner track their own regular/local members (not just travelers-via-passes) in one list, so there's a reason to open the dashboard daily instead of only when a booking comes in. Explicitly the foundation for a future paid subscription tier for owners (not built yet).

- Owner adds a member with a name, phone, optional email, a start date (any date — past/today/future), and a duration (1/3/6/12 months or custom days) → due date is computed.
- Every paid day-pass booking auto-syncs into the same list (`source: booking`), de-duplicated by phone per gym — see the `gym_members` table notes above.
- Owner can send a one-off email reminder to a member who's due soon or overdue (`POST /owner/gym/members/{id}/send-reminder`) — **owner-triggered only, no automated scheduler yet** (there's a `TODO` in `GymMemberController::sendReminder` marking where that would hook in).
- Frontend: `app/dashboard/members/page.tsx` in the Next.js repo is fully wired to this API. `resources/views/members.blade.php` here was also updated to match the real field/column shape as a UI-only reference (no backend calls in the Blade version, by design).

---

## Admin Panel

Internal, one operator, session login at `/admin/login`. Server-rendered Blade under `/admin/*` — no API, no Sanctum, no JavaScript framework, and nothing in the Next.js frontend repo. Every page extends `resources/views/admin/layout.blade.php` and is styled from `public/css/shared.css` only; that is the dark orange theme, **not** the frontend's chartreuse light theme, so don't mix tokens between the two. The plan behind it is `docs/admin-panel-plan.md`.

**Gyms** (`/admin/gyms`) — this is *not* an approval queue. `RegisterService::registerOwner()` creates every gym as `active`, so a gym is live on the marketplace the moment its owner signs up, and that is deliberate. These pages are for the other direction: spot a listing that is wrong (no photos, a silly monthly rate, a bad address) and pause it. Pausing takes it out of search, off the featured list and 404s its public page immediately, because `NearbyGymController`, `FeaturedGymController` and the public `GymController` all require `status = 'active'`. Only `active` and `paused` can be set — `pending` is in the `gyms.status` enum but nothing produces it.

**Bookings** (`/admin/bookings`) — read-only. Filter by status, gym and date range, or search a booking reference or a traveller's phone number. Nothing here edits a booking: a pass and the money behind it are not things to change by hand from a web page.

**Blog** (`/admin/blog`) — write the posts that appear at `/blog` on the website. A post is saved as a draft first and goes live only when somebody presses Publish, so an unfinished one is safe to save; unpublishing clears `published_at` and keeps the row, so a post can come back up unchanged. Reading time is worked out from the body on save rather than typed in.

The body is stored as the editor's own document, as JSON — never as HTML. The website builds its own markup from that document, so a post can only ever produce the handful of tags we decided on, whatever somebody manages to put in the box. `App\Services\Content\RichDocument::sanitise()` is where that promise is kept: it rebuilds the document from scratch on every save, copying across only the node types, marks and attributes on its allowlist and silently dropping the rest. **The editor's own checking does not count** — it runs in a browser, and a browser can be bypassed with one `curl`. A link survives only when its address starts with `https://`, `http://` or `mailto:`; anything else, `javascript:` above all, is dropped and the words stay as ordinary writing.

The writing box is a TipTap editor (`resources/js/admin-blog-editor.js`) offering headings, bulleted and numbered lists, indenting, quotes, bold, italics, underline, strikethrough, inline code, highlight, superscript, subscript, alignment, links and pictures. The hidden `<textarea name="body">` is still the field that posts, so if the script ever fails to load the form submits whatever was already stored. **The bundle is built by hand and committed:** `npm run build:admin-editor` writes `public/js/admin-blog-editor.js`, and the deploy runs `composer install` only — it never runs npm, so a change to the editor source that is not rebuilt and committed simply will not reach the server.

Pictures are uploaded to `POST /admin/content/images` (JPG, PNG or WebP, under 4MB) and land on the gym photo disk, so there is one `GYM_IMAGES_DISK` on the server rather than two that can drift apart. **Only the path is stored in the post**, never a full address — the address is worked out fresh each time the post is read, the same way `GymImage::url()` does it, so moving the files to another disk later is a configuration change rather than a rewrite of every post. A path that does not sit inside `content-images/`, or that holds `..`, `\` or `:`, is refused.

The public side is read-only — `GET /api/blog-posts` and `GET /api/blog-posts/{slug}`, both scoped to published posts, so a draft cannot be read even by guessing its slug. The frontend reads both: `data/blog-posts.ts` over there fetches them on every request, so a post published here is on the website at once without anybody rebuilding the frontend, and `components/RichText.tsx` renders the document node by node against the same allowlist. **Both repos have to move together** whenever the stored format changes, or the website cannot render what this one sends. If this backend is unreachable the blog index shows an empty state rather than anything invented, and a post 404s.

**About page** (`/admin/about`) — the prose on `/about`. One row per titled section, read in the order the list shows, with arrows to move a section up or down. There is no draft state: the About page is a single page somebody edits now and then, and a half-written section is better deleted than hidden. Saving changes the website on its next refresh.

Only the writing comes from here. The hero, the booking steps, the partner terms and the list of live cities stay in the frontend, because they are product facts with layouts of their own rather than writing. If no sections exist, or the backend is unreachable, the page simply shows those designed parts and nothing else.

The writing box is the same editor as the blog — `resources/views/admin/partials/writing-field.blade.php`, included by both forms so they cannot drift — and the same `RichDocument` allowlist runs on save. `GET /api/about` sends the sections, and the frontend reads them on every request, so an edit is on the website the moment it is saved. `database/seeders/AboutSectionSeeder.php` holds the first draft of that prose; it is history once the page has been edited, and running it twice would add everything twice.

**Log in as owner** (button on `/admin/gyms/{gym}`, log at `/admin/impersonations`) — lets the customer success team open a gym owner's account on the website to see what the owner sees. How it works:

1. On the gym page the team member types their name and a reason (both required), optionally ticks **Allow changes**, and presses the button. `Admin\ImpersonationController::store` writes a row to `admin_impersonations` and redirects the browser to `/impersonate?code=...` on the website — `FRONTEND_URL` when `APP_ENV=local`, `FRONTEND_URL_LIVE` on any other environment (picked in `config/app.php`; the QR check-in link uses the same setting). The code is random, works for 60 seconds, works once, and only its sha256 hash is stored.
2. The website's `/impersonate` page calls `POST /api/admin/impersonation/exchange`, gets a normal Sanctum owner token (named `impersonation`) and shows a "viewing as" banner. The exchange is a single `UPDATE ... WHERE started_at IS NULL`, so two requests with the same code cannot both win.
3. `ImpersonationGuard` (in the `auth:sanctum` route group) checks every request made with that token: the row must be live and inside its **60 minute** limit (Sanctum 2 has no token expiry of its own), and the session is **view only by default** — anything but GET/HEAD gets 403 `impersonation_read_only`, except `POST /api/auth/logout`, which the Exit button needs. If **Allow changes** was ticked (`admin_impersonations.read_only = false`) the write check is skipped, but the time limit still applies. Normal tokens pass straight through. Changes made in a write visit are made as the owner, so they are **not** separately logged — only the fact that a write visit happened, by whom and why.
4. Exit, or running out of time, fills in `ended_at` / `ended_how` (`signed_out` or `expired`) on the log row and deletes the token.

The log keeps who (name typed in), which gym and owner, why, when the link was made, opened and ended, and the IP and browser of the admin request. No foreign keys, on purpose: the audit trail has to outlive the gym, the owner and the token. **"Who" is only as honest as the person typing it** — the panel still has one shared password, so the name is not proof; the IP is the check. A per-person admin login is the real fix and is still in the "later" list of `docs/admin-panel-plan.md`. Covered by `tests/Feature/AdminImpersonationTest.php`, which runs `migrate:fresh` and so skips itself on anything but SQLite.

**Settlements** (`/admin/settlements`) — mark a gym-owner payout as paid after sending the UPI transfer by hand. The checkbox just updates `settlements.payout_status`; it does not move money.

All four lists are paginated through `resources/views/admin/partials/pager.blade.php`, because Laravel 9's built-in pagination views are written for Tailwind and there is none on this side. Each list is covered by a composite index from `2026_12_15_000000_add_indexes_for_admin_lists` — `(status, created_at)` on `gyms` and `bookings`, `(payout_status, created_at)` on `settlements` — with the equality column first so MySQL can use one index for both the filter and the sort.

Not built, and each needs backend work first: reviews moderation (the `reviews` table has no hidden or flagged column at all, and hiding a review also means excluding it from `ReviewController::summary`, or it still moves the public star average), user suspension (no column), coverage areas (hardcoded in the frontend, not in the database) and platform analytics (no aggregate queries).

---

## Deployment

**Host:** Webeyesoft — moved off Hostinger.
- Domain: `gym.theswarmneeds.in`
- Server path: `/home/theswarm/domains/gym.theswarmneeds.in/public_html`
- PHP: 8.2 (upgrade from 7.4 done alongside the Webeyesoft move)

**Deploy:** push to `main` → GitHub Actions (`.github/workflows/deploy.yml`) SSHes into the server and runs:
```bash
git pull origin main
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
```
`migrate --force` was added 2026-12-04. Before that the workflow never migrated, so a pushed migration silently did not run on the server: the `gym_images` table was missing and `/api/owner/gym/images` answered `server_error` while the code and routes looked perfectly deployed. Because migrations now run automatically on every push to `main`, treat a destructive migration (dropping or renaming a column) as a release that needs a backup first - the pipeline will not stop to ask.

No rsync anymore (the old Hostinger pipeline's rsync-wiped-other-sites landmine is moot — the deploy mechanism itself changed, not just a flag).

**Note:** this workflow has no explicit "Setup PHP" step — it uses whatever `php`/`composer` the SSH session resolves to on the Webeyesoft server. If you ever see version-mismatch weirdness after a deploy, check that first (`php -v` over SSH) rather than assuming it's a code issue.

**Database:** also moved off the old Hostinger MySQL host to a Webeyesoft-hosted DB. Update `.env` (local and live) with the new credentials — as of this writing that migration is still in progress, don't assume `.env`'s `DB_HOST` is already pointed correctly without checking.

**CORS:** handled by Laravel 9's built-in `Illuminate\Http\Middleware\HandleCors` (registered in `app/Http/Kernel.php`) — the third-party `fruitcake/laravel-cors` package used pre-Laravel-9 has been removed. Config unchanged: `config/cors.php`, allowed origins `http://localhost:3000`, `https://gympass-nextjs.vercel.app`.

---

## Laravel Version / Upgrade Status

Currently **Laravel 9.52.22** (upgraded from 8.83.29). Full gap to latest is 8→9→10→11→12→13 (Laravel doesn't support skipping majors) — this was hop 1 of that sequence, done and committed. Each hop gets tested before starting the next; **don't start 9→10 without being asked.**

**Known issue on the current version:** `composer audit` flags unpatched CVEs in the 9.x line (9.52.22 was 9.x's final release, so these will never get a 9.x patch — fixes only exist from 10.48.29+/12.60+/13.10+ onward). One is directly relevant here: CRLF injection in Laravel's built-in `email` validation rule (CVE-2026-48019), used by `AddGymMemberRequest`/`UpdateGymMemberRequest` and feeding into `Mail::to()` in `GymMemberController::sendReminder()`. Not yet mitigated — a reason to keep moving through the upgrade hops rather than treating 9.x as a stable resting point.

No automated test suite exists (`tests/` is the default unmodified Laravel scaffold) — every upgrade hop and every non-trivial change needs manual verification.

---

## Frontend

| Page | File | Status |
|------|------|--------|
| Homepage | `app/page.tsx` (Next.js) | Real — header now correctly reflects logged-in state |
| Search | `app/search/page.tsx` (Next.js) | Real — nearby search, header wired |
| Gym Detail | `app/search/[id]/page.tsx` + `components/GymDetails.tsx` (Next.js) | Real — full Razorpay checkout flow, booking confirmation modal (traveler name/phone, gym location) |
| Gym Detail (reference) | `resources/views/gym-details.blade.php` | Kept in sync with the Next.js booking flow as the canonical UI reference |
| Owner Dashboard shell | `app/dashboard/layout.tsx` + `DashboardSidebar.tsx` (Next.js) | Real |
| Owner Members | `app/dashboard/members/page.tsx` (Next.js) | Real — wired to `/owner/gym/members`, add/edit/delete/remind |
| Owner Members (reference) | `resources/views/members.blade.php` | UI-only reference, matches the real field shape, no backend calls by design |
| Owner Bookings / Payouts / Reviews / Analytics / QR Scanner | Next.js `app/dashboard/*` | Still static mocks — not wired yet |
| Owner Settings (pricing/amenities/hours) | `components/GymSettings/*` (Next.js) | Real |
| Login / Signup | Next.js `app/(auth)/*` | Real — OTP flow wired |

**Design system:** `public/css/shared.css` (Blade side) — single source of truth, 20+ sections. Font: Syne (display), DM Sans (body), JetBrains Mono. Brand color `#FF5C1A` orange, dark theme `--bg #080808`. The Next.js `app/globals.css` mirrors the same tokens/classes.

---

## Key Services

### `OtpService` (`App\Services\Auth`)
- Two channels, same expiry/attempts/rate limit: `send()`/`verify()` for phone
  (travelers), `sendToEmail()`/`verifyEmail()` for email (owners). The shared
  work lives in the private `createCode()`/`checkCode()` helpers.
- Rate limit: 5 OTPs/hour per phone number or email address. This is **on** —
  it used to be commented out, which was safe only while nothing was actually
  sent. The two `send-otp` routes also carry `throttle:5,1` per IP.
- Email goes out via `App\Mail\OtpMail` + `resources/views/emails/otp.blade.php`,
  sent immediately rather than queued.
- Dev bypass: OTP `0000` always passes in non-production, on both channels
- When MSG91 is ready: remove bypass block + fill in `dispatchSms()`

### `TempTokenService` (`App\Services\Auth`)
- 64-char random token, Cache-stored, 15 min TTL, single-use
- Bridge between OTP verify and register steps
- Payload carries either `phone` (travelers, via `issue()`) or `email`
  (owners, via `issueForEmail()`) — never both. `registerOwner` rejects a token
  with no `email` on it.

### `RazorpayService` (`App\Services`)
- `createOrder(amount, receipt, notes)` → Razorpay order
- `verifySignature(orderId, paymentId, signature)` → bool — checkout-flow verification
- `verifyWebhookSignature(rawPayload, signature)` → bool — webhook-flow verification, separate secret (`RAZORPAY_WEBHOOK_SECRET`)
- `calculateSplit(grossAmount)` → `{gross, commission_pct, commission_amount, payout_amount}`

### `BookingService` (`App\Services`)
- `createOrder(user, plan)` → pending booking + Razorpay order
- `verifyAndActivate(bookingId, orderId, paymentId, signature)` → checkout-flow activation
- `activateFromWebhook(orderId, paymentId)` → webhook-flow activation
- both call a shared private `activate()` — mark paid, create settlement, sync `gym_members`, all in one DB transaction

### `GymMemberService` (`App\Services`)
- `addOrRenew(gym, data)` → manual add/renew from the owner dashboard, upserts by `(gym_id, phone)`
- `syncFromBooking(booking)` → auto-called from `BookingService::activate()`
- `calculateDueDate(startDate, durationType, customDays)` → shared duration math

---

## Environment Variables

```env
APP_NAME="GymPass India"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://gym.theswarmneeds.in
APP_KEY=base64:...

DB_CONNECTION=mysql
DB_HOST=...              # Webeyesoft DB host — confirm this is actually updated, see Deployment
DB_PORT=3306
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...

RAZORPAY_KEY_ID=rzp_live_...
RAZORPAY_KEY_SECRET=...
RAZORPAY_WEBHOOK_SECRET=...      # from Razorpay Dashboard → Settings → Webhooks, NOT the same as key secret
RAZORPAY_COMMISSION_PCT=10

ADMIN_USERNAME=...        # the /admin/login credentials
ADMIN_PASSWORD=...

MAIL_MAILER=smtp          # needs a REAL provider for membership reminders to actually send —
MAIL_HOST=...              # currently often left pointed at a local dev catcher (mailhog), which
MAIL_PORT=...               # fails silently/gracefully (caught, returns server_error) rather than
MAIL_USERNAME=...            # crashing, but won't deliver anything
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=...
```

`CLOUDINARY_*` vars from older docs are not needed — gym photos go to the local `public` disk or to Cloudflare R2, never Cloudinary (see the `gym_images` table above). `GYM_IMAGES_DISK` picks which; the `R2_*` vars are only read when it is set to `r2`.

---

## What's Built vs What's Pending

### ✅ Built and working
- OTP auth (send, verify, register traveler, register owner, login, logout)
- Gym registration with default plans seeded
- Operating hours, gym plans, amenities — owner CRUD
- **Gym photos** — owner uploads up to 8 in Gym Settings → Photos; cover photo shows on search cards and at the top of the gym page
- Razorpay payment — checkout flow + webhook safety-net, booking + settlement record
- **Gym Members (owner CRM)** — manual add/renew, auto-sync from bookings, owner-triggered email reminders
- **Admin settlements panel** — manual payout tracking
- Nearby gym search (haversine)
- Health check endpoints
- Next.js frontend: homepage, search, gym detail + full booking flow, login/signup, owner settings, owner members — all real, not mocked
- GitHub Actions deploy to Webeyesoft
- Laravel 9 (hop 1 of the 8→13 upgrade path)

### 📋 Not yet built (V1 remaining)
- Traveler booking history UI (Next.js `app/dashboard/bookings` etc. still static mocks — note this is the *owner*-side bookings mock; a traveler-facing history view doesn't exist either)
- Owner dashboard notifications on new booking
- SMS/WhatsApp/email booking-confirmation to travelers (TODO left in `BookingService`)
- Automated (scheduled) membership-renewal reminders — currently owner-triggered only (TODO left in `GymMemberController`)

### 🔮 V2 / Future
- **QR pass check-in** — `qr_code` column exists, unused in V1 (manual owner notification instead)
- **Razorpay Payouts API** — automate the manual UPI payout step
- **Subscription/paywall for Gym Members feature** — the stated long-term reason it was built
- **MSG91 production** — replace OTP `0000` bypass
- **Continue Laravel upgrade** — 9→10→11→12→13, one hop at a time
- **Media API** (Cloudinary/Unsplash photo picker) — never actually started, would be new work not "resuming"

---

## Known Issues / Watch Out For

1. **Laravel 9.x has unpatched CVEs** (see [Laravel Version](#laravel-version--upgrade-status)) — one directly touches the `email` validation rule used by Gym Members. Don't linger on this version.
2. **PSR-4 namespace/folder mismatch caused a real production outage once** — `BookingService`/`RazorpayService` declare `namespace App\Services` and must physically live in `app/Services/`, not `app/Services/Auth/` (where the OTP/login services correctly live). A misplacement here passed locally (stale/optimized autoloader) but broke on a fresh `composer install --no-dev` in production. Check this if you ever see "Target class does not exist" in prod but not locally.
3. **DB host migration to Webeyesoft may not be finished in `.env` yet** — verify `DB_HOST` before assuming connectivity issues are something else. The old Hostinger DB account was found locked (repeated failed logins) — consistent with the password-exposure issue below; that DB is being retired, don't reuse its password on the new one.
4. **DB password was exposed in chat at least once** — rotate any DB password that's ever been shared in plaintext.
5. **OTP bypass `0000`** works in all non-production environments, on the phone *and* the email channel — must be removed before real users go live (see `OtpService`).
6. **Owner email OTP depends entirely on SMTP — there is no SMS fallback.** `.env` is set to GoDaddy (`smtpout.secureserver.net:465`) and resolves to `smtps://smtpout.secureserver.net`, which is right. But note two things: `MAIL_SCHEME` is a Laravel **11** key and `config/mail.php` never reads it, so it does nothing here; and `MAIL_ENCRYPTION` is absent, so `config/mail.php` falls back to its default `'tls'`, which `MailManager::createSmtpTransport()` then turns into `smtps` only because the port is 465. It works, but by fallback rather than by intent — set `MAIL_ENCRYPTION=tls` explicitly. `.env.example` still points at `mailhog`, so a fresh deploy that copies it will silently kill owner signup and owner login.
7. **No `role:owner` route middleware exists** — owner-scoping is done in each controller via `$request->user()->gym`. Follow this pattern for new owner endpoints; don't invent a role middleware inconsistent with the rest of the codebase.
8. **`.env` is not in git** — create manually on server after a fresh deploy: `cp .env.example .env && nano .env && php artisan key:generate`.
9. **No automated tests** — `tests/` is the default unmodified Laravel scaffold. Every change needs manual verification (this matters especially for the ongoing Laravel upgrade hops).
10. **Mail isn't configured for real delivery by default** — membership reminders will fail gracefully (caught, returns a clean error) rather than crash, but won't actually send until `MAIL_*` points at a real provider.

---

## Local Development Setup

```bash
# Clone and install
git clone git@github.com:Raj504/webiste-v1.git
cd webiste-v1
composer install

# Environment
cp .env.example .env
php artisan key:generate
# fill in DB credentials for local MySQL, plus RAZORPAY_*, ADMIN_USERNAME/PASSWORD if testing those flows

# Database
php artisan migrate
php artisan db:seed --class=AmenitiesSeeder

# Serve
php artisan serve
# → http://127.0.0.1:8000
```

Requires PHP 8.2+ locally (matches the `^8.0.2` constraint in `composer.json`).

**Test credentials (local):**
- Phone: any number
- OTP: `0000`
- Role: `traveler` or `owner`

---

## Commission Math Example

```
Gym lists 1 Day Pass for ₹100
Traveler pays ₹100 via Razorpay
Razorpay deducts ~₹2.36 (2% + GST)
GymPass receives ~₹97.64
GymPass pays gym ₹90 via UPI (90% of ₹100)
GymPass keeps ~₹7.64 net margin

Settlement record stores:
  gross_amount:      100
  commission_amount: 10   (10% of gross)
  payout_amount:     90   (90% of gross)
  payout_status:     pending → paid (marked manually via /admin/settlements)
```
