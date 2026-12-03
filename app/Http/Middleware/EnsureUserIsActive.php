<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** A user the owner turned off is logged out on their next request (covers old sessions and remember-me). */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        // strict: a freshly built model may not have the column loaded yet (DB default is true)
        if ($request->user()?->active === false) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->withErrors(['email' => 'This account is turned off. Ask the owner.']);
        }

        return $next($request);
    }
}
