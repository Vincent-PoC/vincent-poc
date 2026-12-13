<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;

/** One import action (upload, confirm, discard, roll-back) at a time. */
final class ImportLock
{
    public const KEY = 'evcs-import';

    public static function busy(): JsonResponse
    {
        return response()->json(['message' => 'Another import action is running. Try again when it has finished.'], 409);
    }
}
