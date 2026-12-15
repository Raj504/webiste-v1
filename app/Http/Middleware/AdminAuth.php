<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates the internal admin area on a signed-in session.
 *
 * This replaces AdminBasicAuth, which popped the browser's own username and
 * password box. Three reasons a session is better here:
 *
 *   1. There is a way out. Basic auth has no log out - the browser holds the
 *      credentials until it is quit.
 *   2. The password is sent once, at login, instead of on every single
 *      request for the rest of the session.
 *   3. The login screen can say "wrong username or password" and be styled
 *      like the rest of the panel.
 *
 * Who the admin is has not changed: still one shared username and password
 * from .env (ADMIN_USERNAME / ADMIN_PASSWORD), not a row in the users table.
 * Admin\AuthController is what checks them.
 */
class AdminAuth
{
    /** The session key that says this browser has signed in. */
    public const SESSION_KEY = 'admin_logged_in';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get(self::SESSION_KEY) === true) {
            return $next($request);
        }

        // Remember where they were headed so the login page can send them back,
        // but only for a normal page view - bouncing a POST to the login form
        // and replaying it afterwards is not something to do by accident.
        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('admin.login');
    }
}
