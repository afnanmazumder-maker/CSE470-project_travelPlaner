<?php

namespace App\Http\Middleware;

use App\Models\TravelAgent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * R10: restricts listing management to travel agents.
 */
class EnsureUserIsTravelAgent
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(TravelAgent::isAgent($request->user()), 403, 'Travel agents only.');

        return $next($request);
    }
}
