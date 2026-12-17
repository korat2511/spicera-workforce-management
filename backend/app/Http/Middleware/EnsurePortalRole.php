<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePortalRole
{
    /**
     * Handle an incoming request.
     *
     * Guests are redirected to the portal login; logged-in users whose
     * role isn't in `$roles` get a 403 — `auth` middleware should already
     * run before this, but we redirect defensively in case it's omitted.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('portal.login');
        }

        abort_unless(in_array($user->role, $roles, true), 403);

        return $next($request);
    }
}
