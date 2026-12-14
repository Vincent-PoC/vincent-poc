<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /**
     * Admin login. Returns a Sanctum bearer token for the Authorization header,
     * valid for SANCTUM_EXPIRATION minutes (8 hours by default).
     *
     * @unauthenticated
     */
    public function __invoke(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password) || $user->isDisabled()) {
            // A disabled account gets the same answer as a wrong password; the
            // audit log says why.
            Audit::record(AuditAction::LoginFailed, actor: $credentials['email'], details: $user?->isDisabled() ? ['reason' => 'account disabled'] : []);

            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        $minutes = (int) config('sanctum.expiration');
        $expiresAt = $minutes > 0 ? now()->addMinutes($minutes) : null;
        $token = $user->createToken('admin', ['*'], $expiresAt);
        Audit::record(AuditAction::LoginSucceeded, $user);

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'expires_at' => $expiresAt?->toIso8601String(),
                'user' => ['name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'permissions' => $user->pages()],
            ],
        ]);
    }
}
