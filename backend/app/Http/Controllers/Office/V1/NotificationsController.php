<?php

declare(strict_types=1);

namespace App\Http\Controllers\Office\V1;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\NotificationInboxService;
use App\Modules\Notifications\NotificationPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificationsController extends Controller
{
    public function __construct(
        private OfficeSiteScope $scope,
        private NotificationInboxService $inbox,
        private NotificationPreferences $preferences,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->inbox->listing($this->scope->actor($request), $request->query()));
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['unread_count' => $this->inbox->unreadCount($this->scope->actor($request))]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json($this->inbox->detail($this->scope->actor($request), $id));
    }

    public function read(Request $request, string $id): JsonResponse
    {
        return response()->json($this->inbox->readOne($this->scope->actor($request), $id));
    }

    public function readAll(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $input = $request->validate(['through_sequence' => ['required', 'integer', 'min:0'], 'watermark' => ['required', 'string', 'size:64']]);

        return response()->json([
            'updated' => $this->inbox->readAll($actor, (int) $input['through_sequence'], $input['watermark']),
            'unread_count' => $this->inbox->unreadCount($actor),
        ]);
    }

    public function preferences(Request $request): JsonResponse
    {
        return response()->json(['preferences' => $this->preferences->get($this->scope->actor($request))]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $input = $request->validate(['preferences' => ['required', 'array']]);

        return response()->json(['preferences' => $this->preferences->update($this->scope->actor($request), $input['preferences'])]);
    }
}
