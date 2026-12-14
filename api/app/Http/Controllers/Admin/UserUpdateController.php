<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserUpdateController extends Controller
{
    /**
     * Renames, sets a new password for, disables or enables an admin account.
     * A new password or disabling signs the account out everywhere. The main
     * admin's own account is managed with ADMIN_EMAIL / ADMIN_PASSWORD, not here.
     */
    public function __invoke(Request $request, User $user): JsonResponse
    {
        if ($user->isOwner()) {
            return response()->json(['message' => 'The main admin account is set with ADMIN_EMAIL and ADMIN_PASSWORD.'], 422);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'password' => ['sometimes', 'string', 'min:12', 'max:255'],
            'disabled' => ['sometimes', 'boolean'],
        ]);

        /** @var User $owner */
        $owner = $request->user();
        $actions = [];

        if (isset($data['name']) && $data['name'] !== $user->name) {
            $actions[] = [AuditAction::UserUpdated, ['from' => $user->name, 'to' => $data['name']]];
            $user->name = $data['name'];
        }

        if (isset($data['password'])) {
            $user->password = $data['password'];
            $actions[] = [AuditAction::UserPasswordReset, []];
        }

        if (array_key_exists('disabled', $data) && (bool) $data['disabled'] !== $user->isDisabled()) {
            $user->disabled_at = $data['disabled'] ? now() : null;
            $actions[] = [$data['disabled'] ? AuditAction::UserDisabled : AuditAction::UserEnabled, []];
        }

        $user->save();

        if (isset($data['password']) || $user->isDisabled()) {
            $user->tokens()->delete();
        }

        foreach ($actions as [$action, $details]) {
            Audit::record($action, $owner, target: $user->email, details: $details);
        }

        return response()->json(['data' => User::present($user)]);
    }
}
