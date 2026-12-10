<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tag every request with a fresh `request_id` and the `surface` it belongs to (`admin` for the panel,
 * `app` for the rest), so the logs and the jobs queued during the request carry them. The id is always
 * generated here: an `X-Request-Id` sent by the client is ignored, and the response returns ours.
 */
class AddRequestContext
{
    public const string REQUEST_ID_HEADER = 'X-Request-Id';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::uuid();

        Context::add('request_id', $requestId);
        Context::add('surface', $request->is('admin', 'admin/*') ? 'admin' : 'app');

        $response = $next($request);

        $response->headers->set(self::REQUEST_ID_HEADER, $requestId);

        return $response;
    }
}
