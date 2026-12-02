<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Modules\Notifications\NotificationPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PreferencesController
{
    public function show(Request $request, NotificationPreferences $preferences): JsonResponse
    {
        return response()->json(['preferences' => $preferences->get($request->user())]);
    }

    public function update(Request $request, NotificationPreferences $preferences): JsonResponse
    {
        $input = $request->validate(['preferences' => ['required', 'array']]);

        return response()->json(['preferences' => $preferences->update($request->user(), $input['preferences'])]);
    }
}
