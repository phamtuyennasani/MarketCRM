<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Modules\Notifications\NotificationInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InboxController
{
    public function index(Request $request, NotificationInboxService $inbox): JsonResponse
    {
        return response()->json($inbox->listing($request->user(), $request->query()));
    }

    public function count(Request $request, NotificationInboxService $inbox): JsonResponse
    {
        return response()->json(['unread_count' => $inbox->unreadCount($request->user())]);
    }

    public function show(Request $request, string $id, NotificationInboxService $inbox): JsonResponse
    {
        return response()->json($inbox->detail($request->user(), $id));
    }

    public function read(Request $request, string $id, NotificationInboxService $inbox): JsonResponse
    {
        return response()->json($inbox->readOne($request->user(), $id));
    }

    public function readAll(Request $request, NotificationInboxService $inbox): JsonResponse
    {
        $input = $request->validate(['through_sequence' => ['required', 'integer', 'min:0'], 'watermark' => ['required', 'string', 'size:64']]);

        return response()->json(['updated' => $inbox->readAll($request->user(), (int) $input['through_sequence'], $input['watermark']), 'unread_count' => $inbox->unreadCount($request->user())]);
    }
}
