<?php

declare(strict_types=1);

namespace App\Http\Controllers\Office\V1;

use App\Http\Controllers\Controller;
use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Actions\RecoverNotificationOutbox;
use App\Modules\Notifications\Actions\SendAdminAnnouncement;
use App\Modules\Notifications\Gateways\FcmHttpV1PushGateway;
use App\Modules\Notifications\NotificationAccess;
use App\Modules\Notifications\NotificationInboxService;
use App\Modules\Notifications\NotificationPreferences;
use App\Modules\Notifications\Queries\AnnouncementQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Symfony\Component\HttpFoundation\Response;

final class NotificationsController extends Controller
{
    public function __construct(
        private OfficeSiteScope $scope,
        private Access $access,
        private NotificationAccess $notificationAccess,
        private NotificationInboxService $inbox,
        private NotificationPreferences $preferences,
        private AnnouncementQuery $announcements,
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

    public function announcements(Request $request): JsonResponse
    {
        $page = PageParameters::fromRequest($request);
        $result = $this->announcements->index($this->scope->actor($request), $request->query(), $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $result['filters']);
    }

    public function sendAnnouncement(Request $request, SendAdminAnnouncement $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, $this->scope->body($request));

        return ApiResponse::command(new CommandContext($actor->id, SendAdminAnnouncement::OPERATION, $key, null), $result);
    }

    public function showAnnouncement(Request $request, string $announcement): JsonResponse
    {
        return response()->json(['data' => $this->announcements->show($this->scope->actor($request), $announcement)]);
    }

    public function broadcastAuth(Request $request): Response
    {
        $connection = (string) config('broadcasting.default', 'null');
        if ($connection === 'null' || $connection === 'log') {
            abort(503, 'Kênh thông báo thời gian thực chưa được bật.');
        }

        if (! Broadcast::getChannels()->has('office.user.{userId}')) {
            require base_path('routes/channels.php');
        }

        $result = Broadcast::auth($request);
        if ($result instanceof Response) {
            return $result;
        }

        return response()->json($result);
    }

    public function realtimeConfig(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $this->notificationAccess->authorize($actor);
        $connection = (string) config('broadcasting.default', 'null');
        $reverbKey = config('broadcasting.connections.reverb.key');
        $reverbSecret = config('broadcasting.connections.reverb.secret');
        $reverbAppId = config('broadcasting.connections.reverb.app_id');
        $reverbHost = (string) config('broadcasting.connections.reverb.options.host', '127.0.0.1');
        $reverbPort = (int) config('broadcasting.connections.reverb.options.port', 8080);
        $reverbScheme = (string) config('broadcasting.connections.reverb.options.scheme', 'http');
        $reverbReady = is_string($reverbKey) && $reverbKey !== ''
            && is_string($reverbSecret) && $reverbSecret !== ''
            && is_string($reverbAppId) && $reverbAppId !== '';
        $enabled = (bool) config('notifications.broadcast_realtime', true) && $connection === 'reverb' && $reverbReady;

        return response()->json([
            'data' => [
                'enabled' => $enabled,
                'broadcaster' => $connection,
                'key' => $enabled ? $reverbKey : null,
                'ws_host' => $enabled ? $reverbHost : null,
                'ws_port' => $enabled ? $reverbPort : null,
                'ws_scheme' => $enabled ? $reverbScheme : null,
                'force_tls' => $enabled && $reverbScheme === 'https',
                'auth_endpoint' => '/api/office/v1/broadcasting/auth',
                'channel' => 'office.user.'.$actor->id,
                'event' => 'office.notification.received',
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function pushStatus(Request $request, FcmHttpV1PushGateway $fcm): JsonResponse
    {
        $this->access->authorize($this->scope->actor($request), 'identity.manage');
        $connection = (string) config('broadcasting.default', 'null');
        $reverbConfigured = is_string(config('broadcasting.connections.reverb.key'))
            && config('broadcasting.connections.reverb.key') !== ''
            && is_string(config('broadcasting.connections.reverb.secret'))
            && config('broadcasting.connections.reverb.secret') !== ''
            && is_string(config('broadcasting.connections.reverb.app_id'))
            && config('broadcasting.connections.reverb.app_id') !== '';

        return response()->json([
            'data' => [
                ...$fcm->status(),
                'realtime_enabled' => (bool) config('notifications.broadcast_realtime', true) && $connection === 'reverb' && $reverbConfigured,
                'realtime_broadcaster' => $connection,
                'reverb_configured' => $reverbConfigured,
                'pending_events' => NotificationEvent::query()->whereIn('status', ['PENDING', 'PROCESSING'])->count(),
                'pending_deliveries' => NotificationDelivery::query()->whereIn('status', ['PENDING', 'RETRY', 'SENDING'])->count(),
                'configuration_error_deliveries' => NotificationDelivery::query()->where('status', 'CONFIGURATION_ERROR')->count(),
            ],
        ]);
    }

    public function retryPushConfigErrors(Request $request, RecoverNotificationOutbox $recovery): JsonResponse
    {
        $this->access->authorize($this->scope->actor($request), 'identity.manage');

        return response()->json(['requeued' => $recovery->retryConfigurationFailures()]);
    }
}
