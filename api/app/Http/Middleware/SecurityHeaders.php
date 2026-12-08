<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content-Security-Policy for API responses. The API only serves JSON, so the
 * policy blocks everything. The generated OpenAPI docs page (docs/*) loads its
 * viewer from a CDN, so it is left without a CSP.
 *
 * HSTS, X-Frame-Options, X-Content-Type-Options and Referrer-Policy are added by
 * the nginx config inside serversideup/php (/etc/nginx/server-opts.d/security.conf),
 * so they are not repeated here.
 */
class SecurityHeaders
{
    public const CSP = "default-src 'none'; frame-ancestors 'none'";

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->is('docs', 'docs/*')) {
            $response->headers->set('Content-Security-Policy', self::CSP);
        }

        return $response;
    }
}
