<?php

use App\Http\Controllers\Api\Admin\ImpersonationController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\ProfileController;
use App\Http\Controllers\Api\NearbyGymController;
use App\Http\Controllers\GymController;
use App\Http\Controllers\Api\Owner\GymPlanController;
use App\Http\Controllers\Api\Owner\GymAmenityController;
use App\Http\Controllers\Api\Owner\GymImageController;
use App\Http\Controllers\Api\Owner\GymMemberController;
use App\Http\Controllers\Api\Owner\InvoiceController;
use App\Http\Controllers\Api\Owner\BookingController as OwnerBookingController;
use App\Http\Controllers\Api\Owner\DashboardController;
use App\Http\Controllers\Api\Owner\QrCodeController;
use App\Http\Controllers\Api\CheckInController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\FeaturedGymController;
use App\Http\Controllers\Api\PayoutController;
use App\Http\Controllers\Api\RazorpayWebhookController;
use App\Http\Controllers\Api\AboutController;
use App\Http\Controllers\Api\BlogPostController;
use App\Http\Controllers\Api\ReviewController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Auth — Public routes (no token required)
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->group(function () {

    Route::post('send-otp', [AuthController::class, 'sendOtp']);

    Route::post('verify-otp', [AuthController::class, 'verifyOtp']);

    Route::post('register/traveler', [AuthController::class, 'registerTraveler']);
    Route::post('register/owner',    [AuthController::class, 'registerOwner']);


    Route::post('login/send-otp', [LoginController::class, 'sendOtp']);

    Route::post('login', [LoginController::class, 'login']);

    // Gym owners verify an email address instead of a phone number, because we
    // have no SMS provider yet. The phone routes above stay for travelers, and
    // for owners who signed up before this change.
    //
    // throttle:5,1 caps a single IP at 5 sends a minute. OtpService also caps
    // each email address at 5 sends an hour — one stops an attacker hammering
    // the endpoint, the other stops one inbox being mailbombed from many IPs.
    Route::post('owner/send-otp',   [AuthController::class, 'sendOwnerOtp'])->middleware('throttle:5,1');
    Route::post('owner/verify-otp', [AuthController::class, 'verifyOwnerOtp']);

    Route::post('owner/login/send-otp', [LoginController::class, 'sendOwnerOtp'])->middleware('throttle:5,1');
    Route::post('owner/login',          [LoginController::class, 'ownerLogin']);
});

/*
|--------------------------------------------------------------------------
| Auth — Protected routes (Sanctum token required)
|--------------------------------------------------------------------------
*/
Route::get('/gyms/nearby', [NearbyGymController::class, 'index']);
Route::get('/gyms/{id}/plans', [GymController::class, 'plans']);

// Public: the homepage calls this before anyone signs in. Registered above
// /gyms/{id} so that a wildcard route can never read "featured" as a gym id.
Route::get('/gyms/featured', [FeaturedGymController::class, 'index']);

// Public: anyone browsing a gym page reads its reviews without logging in.
// ReviewController::publicIndex hand-builds the payload so no reviewer phone
// number or email address can leak out, the same way GymController::show
// withholds qr_token and upi_id.
Route::get('/gyms/{gymId}/reviews', [ReviewController::class, 'publicIndex'])
    ->whereNumber('gymId');

// Public so a traveller can read a gym's page before signing up.
// whereNumber matters: without it this would also match "/gyms/check-in",
// swallowing the check-in route registered further down.
// GymController::show deliberately leaves out qr_token and upi_id.
Route::get('/gyms/{id}', [GymController::class, 'show'])->whereNumber('id');

// Called by Razorpay's servers, not the FE — must stay outside auth:sanctum.
// Public: the blog at /blog on the website. Read-only, and only ever serves
// posts that have been published in the admin area.
Route::get('/about',              [AboutController::class, 'index']);
Route::get('/blog-posts',         [BlogPostController::class, 'index']);
Route::get('/blog-posts/{slug}',  [BlogPostController::class, 'show']);

Route::post('/webhooks/razorpay', [RazorpayWebhookController::class, 'handle']);

// The website's half of the admin panel's "Log in as owner". Public, because
// the website has no token yet - the one-time code is the credential. The
// throttle caps guessing: 10 tries a minute per IP against a 48 character code.
Route::post('/admin/impersonation/exchange', [ImpersonationController::class, 'exchange'])
    ->middleware('throttle:10,1');

// impersonation.guard lets normal tokens straight through. It only does
// something for a token made by "Log in as owner": time limit and read-only.
Route::middleware(['auth:sanctum', 'impersonation.guard'])->group(function () {

    Route::prefix('auth')->group(function () {
        Route::post('logout', [LoginController::class, 'logout']);
        Route::get('me',      [LoginController::class, 'me']);
        Route::get('profile',  [ProfileController::class, 'show']);
        Route::post('profile', [ProfileController::class, 'update']);
    });

    // Registered before /gyms/{id} below — an unconstrained {id} segment
    // would otherwise greedily match "check-in" as if it were a gym id.
    Route::get(  '/gyms/check-in/{token}', [CheckInController::class, 'show']);
    Route::post( '/gyms/check-in/{token}', [CheckInController::class, 'store']);

    // GET /gyms/{id} is public now — see the route above the auth group.
    Route::put('/gyms/{id}', [GymController::class, 'update']);
    Route::post('/gyms/{id}/operating-hours', [GymController::class, 'updateOperatingHours']);
    Route::get('/gyms/{id}/operating-hours', [GymController::class, 'operatingHours']);

    Route::prefix('owner/gym/plans')->group(function () {
        Route::get(    '/',         [GymPlanController::class, 'index']);    
        Route::post(   '/',         [GymPlanController::class, 'store']);    
        Route::put(    '/{planId}', [GymPlanController::class, 'update']);   
        Route::delete( '/{planId}', [GymPlanController::class, 'destroy']);  
    });

    Route::prefix('owner/gym/amenities')->group(function () {
        Route::get(  '/',        [GymAmenityController::class, 'index']);     // GET all + selected
        Route::post( '/sync',    [GymAmenityController::class, 'sync']);      // save selection
        Route::post( '/custom',  [GymAmenityController::class, 'addCustom']); // add new amenity
    });

    Route::prefix('owner/gym/images')->group(function () {
        Route::get(   '/',         [GymImageController::class, 'index']);
        Route::post(  '/',         [GymImageController::class, 'store']);    // multipart images[]
        Route::post(  '/reorder',  [GymImageController::class, 'reorder']);  // first id = cover photo
        Route::delete('/{imageId}', [GymImageController::class, 'destroy']);
    });

    Route::prefix('owner/gym/members')->group(function () {
        Route::get(   '/',                        [GymMemberController::class, 'index']);
        Route::post(  '/',                        [GymMemberController::class, 'store']);
        Route::put(   '/{memberId}',               [GymMemberController::class, 'update']);
        Route::delete('/{memberId}',               [GymMemberController::class, 'destroy']);
        Route::post(  '/{memberId}/send-reminder', [GymMemberController::class, 'sendReminder']);
    });

    Route::prefix('owner/gym/invoices')->group(function () {
        Route::get('/',                     [InvoiceController::class, 'index']);
        Route::get('/{invoiceId}',          [InvoiceController::class, 'show']);
        Route::get('/{invoiceId}/download', [InvoiceController::class, 'download']);
    });

    // Read-only on purpose. There is no endpoint to mark a payout as paid —
    // moving money to a gym stays a human action outside this API.
    Route::prefix('owner/gym/payouts')->group(function () {
        Route::get('/summary', [PayoutController::class, 'summary']);
        Route::get('/',        [PayoutController::class, 'index']);
    });

    Route::prefix('owner/gym/bookings')->group(function () {
        Route::get('/', [OwnerBookingController::class, 'index']);
    });

    // The gym is resolved from the logged-in owner, so there is no gym id in
    // the URL and an owner can only ever read their own gym's reviews.
    Route::prefix('owner/gym/reviews')->group(function () {
        Route::get('/summary', [ReviewController::class, 'summary']);
        Route::get('/',        [ReviewController::class, 'index']);

        Route::post('/{reviewId}/reply', [ReviewController::class, 'reply'])
            ->whereNumber('reviewId');
    });

    Route::get('owner/gym/dashboard', [DashboardController::class, 'index']);

    Route::prefix('owner/gym/qr-code')->group(function () {
        Route::get(  '/',            [QrCodeController::class, 'show']);
        Route::post( '/regenerate',  [QrCodeController::class, 'regenerate']);
    });
    Route::get('owner/gym/check-ins', [QrCodeController::class, 'checkIns']);

    Route::prefix('bookings')->group(function () {
        Route::get(  '/',                [BookingController::class, 'index']);
        Route::get(  '/{id}',           [BookingController::class, 'show']);
        Route::post( '/create-order',   [BookingController::class, 'createOrder']);
        Route::post( '/verify-payment', [BookingController::class, 'verifyPayment']);
    });

    // Any logged-in user reviews any gym, once per gym — no booking needed.
    // Both of these must stay inside this group: public, they would let anyone
    // write a review as nobody and rewrite somebody else's review.
    Route::post('reviews', [ReviewController::class, 'store']);

    // A user rewrites their own review. The controller returns 403 to anyone
    // else.
    Route::put('reviews/{reviewId}', [ReviewController::class, 'update'])
        ->whereNumber('reviewId');

});