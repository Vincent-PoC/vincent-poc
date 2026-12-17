<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `page:imports`, `page:ops`, `page:audit`, `page:users`: only an account that
 * was given that page gets through (the main admin has them all). Others get 403.
 */
class EnsurePageAccess
{
    public function handle(Request $request, Closure $next, string $page): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->canUse($page)) {
            return response()->json(['message' => 'You have not been given access to this page.'], 403);
        }

        return $next($request);
    }
}
