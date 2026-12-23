<?php

namespace DiscordPings\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * For a page that any one of several permissions opens, where Laravel's own
 * can: takes a single one. Somebody with none of them is refused the way
 * can: would have.
 */
class CanAny
{
    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        if (! Gate::any($permissions)) {
            Gate::authorize($permissions[0]);
        }

        return $next($request);
    }
}
