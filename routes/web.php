<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\GymController;
use App\Http\Controllers\Admin\SettlementController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
// Aliased because App\Http\Controllers\GymController is the public one, already
// imported above. Same short name, two different controllers.
use App\Http\Controllers\Admin\GymController as AdminGymController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\ImpersonationController as AdminImpersonationController;
use App\Http\Controllers\Admin\AboutSectionController as AdminAboutSectionController;
use App\Http\Controllers\Admin\ContentImageController as AdminContentImageController;
use App\Http\Controllers\Admin\BlogPostController as AdminBlogPostController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::controller(HomeController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/search', 'search')->name('search');
    Route::get('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/gym-details', 'gymDetails')->name('gym-details');
    Route::get('/signup', 'signup')->name('signup');
    Route::get('/login', 'login')->name('login');
    Route::get('/profile', 'profile')->name('profile');
    Route::get('/my-bookings', 'myBookings')->name('my-bookings');
    Route::get('/check-in', 'checkIn')->name('check-in-reference');
});
Route::controller(GymController::class)->group(function () {
    Route::get('/bookings', 'bookings')->name('bookings');
    Route::get('/qr-scanner', 'QrScanner')->name('qr-scanner');
    Route::get('/payouts', 'payouts')->name('payouts');
    Route::get('/members', 'members')->name('members');
    Route::get('/gym-settings', 'gymSettings')->name('gym-settings');
    Route::get('/reviews', 'reviews')->name('reviews');
    Route::get('/analytics', 'analytics')->name('analytics');
});

// Internal — Raj only. One shared username and password from .env
// (ADMIN_USERNAME / ADMIN_PASSWORD), typed into /admin/login and then kept in
// the session. Not a real user role; the app still has no admin role.
//
// The login pages sit OUTSIDE the gated group below, or signing in would
// require being signed in already.
//
// throttle:5,1 on the POST: five attempts a minute per IP. These routes are in
// routes/web.php, which is NOT in the 'api' middleware group, so 'throttle:api'
// never reaches them, and without a limit of their own a shared password could
// be guessed as fast as the server answers.
Route::prefix('admin')->group(function () {
    Route::get('/login',  [AdminAuthController::class, 'showLogin'])->name('admin.login');
    Route::post('/login', [AdminAuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('admin.login.attempt');
});

// Everything below needs a signed-in session. throttle:60,1 is generous for one
// person clicking around and still caps a runaway script.
Route::middleware(['admin.auth', 'throttle:60,1'])->prefix('admin')->group(function () {

    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('admin.logout');

    Route::get('/settlements', [SettlementController::class, 'index'])->name('admin.settlements');
    Route::post('/settlements/{settlement}/toggle-paid', [SettlementController::class, 'togglePaid'])->name('admin.settlements.toggle-paid');

    // Gym listings. Not an approval queue — a gym is already live by the time
    // it shows up here, because RegisterService creates it as 'active'. This
    // is where a listing that turns out to be wrong gets paused.
    Route::get('/gyms', [AdminGymController::class, 'index'])->name('admin.gyms');
    Route::get('/gyms/{gym}', [AdminGymController::class, 'show'])->name('admin.gyms.show');
    Route::post('/gyms/{gym}/status', [AdminGymController::class, 'updateStatus'])->name('admin.gyms.status');

    // "Log in as owner" for the customer success team, and the log of it.
    // The POST is throttled harder than the page group: each press writes a
    // row and makes a working code.
    Route::post('/gyms/{gym}/impersonate', [AdminImpersonationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('admin.gyms.impersonate');
    Route::get('/impersonations', [AdminImpersonationController::class, 'index'])->name('admin.impersonations');

    Route::get('/bookings', [AdminBookingController::class, 'index'])->name('admin.bookings');

    // The blog. Posts are written here and read by the public API at
    // /api/blog-posts; nothing else creates them.
    Route::get('/blog',                   [AdminBlogPostController::class, 'index'])->name('admin.blog');
    Route::get('/blog/create',            [AdminBlogPostController::class, 'create'])->name('admin.blog.create');
    Route::post('/blog',                  [AdminBlogPostController::class, 'store'])->name('admin.blog.store');

    // Pictures for anything written in the admin editor, blog or otherwise.
    Route::post('/content/images',        [AdminContentImageController::class, 'store'])->name('admin.content.images');

    Route::get('/blog/{post}/edit',       [AdminBlogPostController::class, 'edit'])->name('admin.blog.edit');
    Route::post('/blog/{post}',           [AdminBlogPostController::class, 'update'])->name('admin.blog.update');
    Route::post('/blog/{post}/publish',   [AdminBlogPostController::class, 'togglePublished'])->name('admin.blog.publish');
    Route::post('/blog/{post}/delete',    [AdminBlogPostController::class, 'destroy'])->name('admin.blog.destroy');

    Route::get('/about',                   [AdminAboutSectionController::class, 'index'])->name('admin.about');
    Route::get('/about/create',            [AdminAboutSectionController::class, 'create'])->name('admin.about.create');
    Route::post('/about',                  [AdminAboutSectionController::class, 'store'])->name('admin.about.store');
    Route::get('/about/{section}/edit',    [AdminAboutSectionController::class, 'edit'])->name('admin.about.edit');
    Route::post('/about/{section}',        [AdminAboutSectionController::class, 'update'])->name('admin.about.update');
    Route::post('/about/{section}/move',   [AdminAboutSectionController::class, 'move'])->name('admin.about.move');
    Route::post('/about/{section}/delete', [AdminAboutSectionController::class, 'destroy'])->name('admin.about.destroy');
});