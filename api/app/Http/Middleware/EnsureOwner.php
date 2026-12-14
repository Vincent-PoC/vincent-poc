<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only the main admin (role `owner`, seeded from ADMIN_EMAIL) gets through:
 * the Ops page and account management. Other admins get 403.
 */
class EnsureOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isOwner()) {
            return response()->json(['message' => 'Only the main admin can do this.'], 403);
        }

        return $next($request);
    }
}
