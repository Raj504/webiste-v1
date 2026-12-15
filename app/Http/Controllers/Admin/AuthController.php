<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sign in and out of the internal admin area.
 *
 * There is still only one admin and no admin row in the users table: the
 * username and password come from .env, the same ADMIN_USERNAME and
 * ADMIN_PASSWORD that HTTP basic auth used before this. What changed is that
 * they are typed into a page once and the answer is kept in the session, so
 * there is a real log out and the password is not resent on every request.
 */
class AuthController extends Controller
{
    /**
     * GET /admin/login
     */
    public function showLogin(Request $request): View|RedirectResponse
    {
        // Already signed in: no reason to look at the login page.
        if ($request->session()->get(AdminAuth::SESSION_KEY) === true) {
            return redirect()->route('admin.gyms');
        }

        return view('admin.login');
    }

    /**
     * POST /admin/login
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        if (!$this->credentialsAreCorrect($credentials['username'], $credentials['password'])) {
            // One message for a wrong username and a wrong password alike, so
            // the page never confirms that a username exists. withInput keeps
            // the username box filled; the password box is deliberately not
            // remembered.
            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Wrong username or password.']);
        }

        // A fresh session id on login, so a session id an attacker planted in
        // the browser beforehand cannot become a signed-in one.
        $request->session()->regenerate();
        $request->session()->put(AdminAuth::SESSION_KEY, true);

        // Back to the page they were trying to reach, or the gym list.
        return redirect()->intended(route('admin.gyms'));
    }

    /**
     * POST /admin/logout
     */
    public function logout(Request $request): RedirectResponse
    {
        // Throw the whole session away rather than just unsetting the flag, and
        // issue a new CSRF token with it.
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('admin.login')
            ->with('status', 'Signed out.');
    }

    /**
     * Checks what was typed against .env.
     *
     * hash_equals compares in constant time, so the answer cannot be guessed a
     * character at a time by measuring how long the comparison took.
     *
     * If either value is missing from .env this returns false, so a blank
     * ADMIN_PASSWORD locks the admin area instead of opening it. AdminBasicAuth
     * failed closed the same way; keep it that way.
     */
    private function credentialsAreCorrect(string $username, string $password): bool
    {
        $validUsername = config('admin.username');
        $validPassword = config('admin.password');

        if (!$validUsername || !$validPassword) {
            return false;
        }

        return hash_equals((string) $validUsername, $username)
            && hash_equals((string) $validPassword, $password);
    }
}
