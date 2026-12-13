<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LogoutController extends Controller
{
    /**
     * Revokes the token used for this request.
     */
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        // Bearer tokens only (sanctum.guard is empty), so this is a stored token.
        $user->currentAccessToken()->delete();
        Audit::record(AuditAction::Logout, $user);

        return response()->noContent();
    }
}
