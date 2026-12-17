<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserStoreController extends Controller
{
    /**
     * Adds an admin account with an initial password, which the admin adding
     * it hands over, and the admin pages it may use (Data management unless
     * chosen otherwise). One can only give the pages one has.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::in(User::PAGES)],
        ]);

        /** @var User $owner */
        $owner = $request->user();
        $requested = array_values(array_unique($data['permissions'] ?? User::DEFAULT_PAGES));
        if (array_diff($requested, $owner->pages()) !== []) {
            return response()->json(['message' => 'You can only give pages you can open yourself.'], 422);
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
            'role' => User::ROLE_ADMIN,
            'permissions' => $owner->grant($requested),
        ]);

        Audit::record(AuditAction::UserCreated, $owner, target: $user->email, details: ['name' => $user->name, 'pages' => implode(', ', $user->pages()) ?: 'none']);

        return response()->json(['data' => User::present($user)], 201);
    }
}
