<?php

namespace App\Http\Middleware;

use App\Http\Routes\RoutesWebFront;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RedirectIfAuthenticated
{
    /**
     * Handle an incoming request.
     *
     * @param  Request  $request
     * @param  string|null  $guard
     */
    public function handle($request, Closure $next, $guard = null)
    {
        if (Auth::guard($guard)->check()) {
            return redirect(route(RoutesWebFront::FRONT_ACCOUNT_PROFILE));
        }

        return $next($request);
    }
}
