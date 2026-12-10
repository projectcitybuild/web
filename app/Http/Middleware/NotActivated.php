<?php

namespace App\Http\Middleware;

use App\Http\Routes\RoutesWebFront;
use Closure;
use Illuminate\Http\Request;

/**
 * Prevents access if the account has already been activated
 */
class NotActivated
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()->activated) {
            return redirect()->route(RoutesWebFront::FRONT_ACCOUNT_PROFILE);
        }
        return $next($request);
    }
}
