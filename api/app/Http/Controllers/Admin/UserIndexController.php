<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class UserIndexController extends Controller
{
    /**
     * The admin accounts, main admin first. Main admin only.
     */
    public function __invoke(): JsonResponse
    {
        $users = User::query()
            ->orderByRaw("case when role = 'owner' then 0 else 1 end")
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $users->map(fn (User $user): array => User::present($user))->all()]);
    }
}
