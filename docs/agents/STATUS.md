# STATUS: Reviews and Payouts pages on real data
**1. Shipped**
Backend (this worktree):
- database/migrations/2026_12_10_000000_create_reviews_table.php: creates reviews table
- app/Models/Review.php: review model and relations
- app/Http/Controllers/Api/ReviewController.php: list, summary, reply, create reviews
- routes/reviews.php: review routes, must be required
- app/Models/Gym.php: added reviews() relation (shared file)
- app/Http/Controllers/Api/PayoutController.php: payout summary and history
- routes/payouts.php: payout routes, must be required
Frontend (C:\frontend):
- app/dashboard/reviews/page.tsx: real reviews page
- app/dashboard/payouts/page.tsx: real payouts page
**2. API surface**
All need a Sanctum bearer token. The gym comes from the logged-in user, never from the URL.
- GET /api/owner/gym/reviews: gym owner (user must own a gym)
- GET /api/owner/gym/reviews/summary: gym owner
- POST /api/owner/gym/reviews/{reviewId}/reply: gym owner, own gym's reviews only
- POST /api/reviews: any logged-in user with a paid booking at that gym
- GET /api/owner/gym/payouts/summary: gym owner
- GET /api/owner/gym/payouts: gym owner
**3. Manual steps still pending (do in this order)**
1. In routes/api.php, inside the auth:sanctum group, add: require __DIR__ . '/reviews.php';
2. In the same group, add: require __DIR__ . '/payouts.php';
   Never put either line outside that group. Outside it, anyone can read reviews and payout money.
3. Run php artisan migrate. This creates the reviews table. Until then review endpoints return 500.
4. Run php artisan route:list. Check that all six new routes show.
5. Deploy the backend first.
6. Deploy the frontend after step 5. Without the routes, both pages show their error state.
7. Log in as a real owner and check the Reviews and Payouts pages in every state.
**4. Not verified**
- No migration has run. The reviews table has never been created.
- No php artisan command has run. There is no vendor folder, so nothing boots.
- No endpoint has been called. JSON shapes come from reading code only.
- The unique index on the nullable booking_id, plus its foreign key, is untested on MySQL.
- The summary query's EXPLAIN plan was never seen.
- routes/reviews.php and routes/payouts.php have never loaded.
- The Reviews page has never shown a populated list. No review rows exist.
- Payout sums may come back as strings. The code casts to int, but this is untested.
- Payouts with zero rows: last_page is 1. Untested.
- Neither page was opened in a browser. next build only type-checks them.
- Cross-gym isolation is checked by reading code only. No test with two owners.
- Nobody checked how settlement rows are created (the webhook).
- Nobody checked what happens to a settlement when its booking is cancelled or refunded.
- Whole rupees (not paise) is assumed, not confirmed.
**5. Risks (worst first)**
1. Money overstated: payouts may count settlements for cancelled or unpaid bookings as owed.
2. Wrong payout figures if the code that writes settlements has a bug. Not audited.
3. Public data if either require line sits outside the auth group. Gym money and reviews open to anyone.
4. Cross-gym leak: scoping looks correct, but never tested live. A bug shows one gym's money to another owner.
5. Paying gyms is manual. No endpoint marks a settlement as paid.
6. If amounts are paise, not rupees, every payout figure is 100 times too small.
7. Reviews stay empty until travellers can post. No frontend form calls POST /api/reviews yet.
8. Filter chips only filter the 15 reviews on screen, not all reviews.
9. One review per booking, and no edit. A wrong review cannot be fixed.
10. Deleting a booking removes its reference from the review. The "verified booking" line disappears.
11. Shared file: BRAVO edited app/Models/Gym.php. CHARLIE avoided it. Check it before commit.
12. Conflict: BRAVO says failed validation returns 422. CLAUDE.md says the codebase returns 401 on purpose.
13. Convention: BRAVO's controller sits in Api/, not Api/Owner/, unlike the other owner controllers.
