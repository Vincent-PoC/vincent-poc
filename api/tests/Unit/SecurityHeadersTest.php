<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

function runSecurityHeaders(string $path): Response
{
    return (new SecurityHeaders)->handle(
        Request::create($path),
        fn () => new Response('ok'),
    );
}

it('adds a deny-all CSP to API responses', function (string $path) {
    expect(runSecurityHeaders($path)->headers->get('Content-Security-Policy'))
        ->toBe("default-src 'none'; frame-ancestors 'none'");
})->with(['/api/ping', '/health']);

it('leaves the OpenAPI docs page without a CSP so its viewer can load', function (string $path) {
    expect(runSecurityHeaders($path)->headers->has('Content-Security-Policy'))->toBeFalse();
})->with(['/docs/api', '/docs/api.json']);
