<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\GymController;
use App\Http\Controllers\Admin\SettlementController;
// Aliased because App\Http\Controllers\GymController is the public one, already
// imported above. Same short name, two different controllers.
use App\Http\Controllers\Admin\GymController as AdminGymController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;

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

// Internal — Raj only. Gated by shared basic-auth creds (ADMIN_USERNAME/ADMIN_PASSWORD in .env),
// not a real user role, since the app has no admin role yet.
//
// throttle:20,1 caps this whole area at 20 requests a minute per IP. These
// routes are in routes/web.php, which is NOT in the 'api' middleware group, so
// 'throttle:api' never reaches them and AdminBasicAuth has no rate limit of
// its own. Without this, a shared password is guessable as fast as the server
// can answer. Twenty a minute is plenty for one person clicking around.
Route::middleware(['admin.auth', 'throttle:20,1'])->prefix('admin')->group(function () {
    Route::get('/settlements', [SettlementController::class, 'index'])->name('admin.settlements');
    Route::post('/settlements/{settlement}/toggle-paid', [SettlementController::class, 'togglePaid'])->name('admin.settlements.toggle-paid');

    // Gym listings. Not an approval queue — a gym is already live by the time
    // it shows up here, because RegisterService creates it as 'active'. This
    // is where a listing that turns out to be wrong gets paused.
    Route::get('/gyms', [AdminGymController::class, 'index'])->name('admin.gyms');
    Route::get('/gyms/{gym}', [AdminGymController::class, 'show'])->name('admin.gyms.show');
    Route::post('/gyms/{gym}/status', [AdminGymController::class, 'updateStatus'])->name('admin.gyms.status');

    Route::get('/bookings', [AdminBookingController::class, 'index'])->name('admin.bookings');
});