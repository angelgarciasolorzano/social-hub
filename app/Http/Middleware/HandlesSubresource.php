<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mark the request of a file that a page loads, such as an image, as one that is not a visit. Laravel then does not
 * save it as the previous page nor as the page to open after signing in, and answers errors without redirecting.
 */
class HandlesSubresource
{
    /**
     * Handle an incoming request. It must run before the authentication middleware.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
