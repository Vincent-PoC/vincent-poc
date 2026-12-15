<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class MePasswordController extends Controller
{
    /**
     * An admin changes their own password, giving the current one. Other
     * sessions of the account are signed out; this one stays. The main
     * admin's password is ADMIN_PASSWORD (set again on every deploy), so it
     * cannot be changed here.
     */
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isOwner()) {
            return response()->json(['message' => 'The main admin password is ADMIN_PASSWORD: change it in Railway.'], 422);
        }

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed', 'different:current_password'],
        ], [
            'password.different' => 'The new password must be different from the current one.',
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is not right.']);
        }

        $user->password = $data['password'];
        $user->save();

        // Sign out the account's other sessions, not this one.
        $current = PersonalAccessToken::findToken((string) $request->bearerToken());
        $user->tokens()->when($current, fn ($q, PersonalAccessToken $t) => $q->whereKeyNot($t->getKey()))->delete();

        Audit::record(AuditAction::PasswordChanged, $user, target: $user->email);

        return response()->noContent();
    }
}
