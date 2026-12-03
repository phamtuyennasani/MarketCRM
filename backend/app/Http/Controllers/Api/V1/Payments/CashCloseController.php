<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Payments\CashClose\Actions\AcknowledgeCashDispute;
use App\Modules\Payments\CashClose\Actions\ApproveCashCount;
use App\Modules\Payments\CashClose\Actions\CancelCashFundMovement;
use App\Modules\Payments\CashClose\Actions\ConfirmCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovementConfirmation;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\ReleaseRetainedCash;
use App\Modules\Payments\CashClose\Actions\ResolveCashHandover;
use App\Modules\Payments\CashClose\Actions\ReturnCashCount;
use App\Modules\Payments\CashClose\Actions\SaveCashCount;
use App\Modules\Payments\CashClose\Actions\SaveCashHandover;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\CashClose\Actions\SubmitCashCount;
use App\Modules\Payments\CashClose\Http\CashCloseHttpInput;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;
use App\Modules\Payments\CashClose\Queries\CashFundMovementQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CashCloseController extends Controller
{
    public function counts(Request $request, CashCloseQuery $query): JsonResponse
    {
        return response()->json($query->counts($request->user(), $request->query()));
    }

    public function count(Request $request, string $count, CashCloseQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->count($request->user(), $count)]);
    }

    public function shiftCount(Request $request, string $shift, CashCloseQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->shift($request->user(), $shift)]);
    }

    public function countTransition(Request $request, string $count, string $verb): JsonResponse
    {
        $action = match ($verb) {
            'save' => app(SaveCashCount::class), 'submit' => app(SubmitCashCount::class),
            'return' => app(ReturnCashCount::class), 'approve' => app(ApproveCashCount::class),
            default => abort(404),
        };
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, CashCloseHttpInput::count($this->body($request, true), $count, $verb));

        return $this->command($request, 'cash.counts.'.$verb, $key, $result);
    }

    public function handovers(Request $request, CashCloseQuery $query): JsonResponse
    {
        return response()->json($query->handovers($request->user(), $request->query()));
    }

    public function handover(Request $request, string $handover, CashCloseQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->handover($request->user(), $handover, $request->query())]);
    }

    public function handoverLine(Request $request, string $line, CashCloseQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->line($request->user(), $line)]);
    }

    public function createHandover(Request $request, string $count, CreateCashHandover $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, CashCloseHttpInput::handover($this->body($request, true), $count, 'create'));

        return $this->command($request, 'cash.handovers.create', $key, $result);
    }

    public function handoverTransition(Request $request, string $handover, string $verb): JsonResponse
    {
        $action = match ($verb) {
            'save' => app(SaveCashHandover::class), 'send' => app(SendCashHandover::class), default => abort(404),
        };
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, CashCloseHttpInput::handover($this->body($request, true), $handover, $verb));

        return $this->command($request, 'cash.handovers.'.$verb, $key, $result);
    }

    public function lineTransition(Request $request, string $line, string $verb): JsonResponse
    {
        $action = match ($verb) {
            'release' => app(ReleaseRetainedCash::class), 'receive' => app(ReceiveCashHandover::class),
            'dispute' => app(AcknowledgeCashDispute::class), 'resolve' => app(ResolveCashHandover::class), default => abort(404),
        };
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, CashCloseHttpInput::line($this->body($request, true), $line, $verb));

        return $this->command($request, 'cash.handovers.'.$verb, $key, $result);
    }

    public function movements(Request $request, CashFundMovementQuery $query): JsonResponse
    {
        return response()->json($query->index($request->user(), $request->query()));
    }

    public function movement(Request $request, string $movement, CashFundMovementQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $movement)]);
    }

    public function previewMovement(Request $request, string $session, CashQuery $query, PreviewCashFundMovement $action): JsonResponse
    {
        $context = $query->session($request->user(), $session);

        return response()->json(['data' => $action->handle($request->user(), CashCloseHttpInput::createMovement($this->body($request), $context['site_id'], $session))]);
    }

    public function createMovement(Request $request, string $session, CashQuery $query, CreateCashFundMovement $action): JsonResponse
    {
        $context = $query->session($request->user(), $session);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, CashCloseHttpInput::createMovement($this->body($request, true), $context['site_id'], $session, true));

        return $this->command($request, 'cash.fund-movements.create', $key, $result);
    }

    public function previewMovementConfirmation(Request $request, string $movement, PreviewCashFundMovementConfirmation $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), CashCloseHttpInput::confirmMovement($this->body($request), $movement))]);
    }

    public function confirmMovement(Request $request, string $movement, ConfirmCashFundMovement $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, CashCloseHttpInput::confirmMovement($this->body($request, true), $movement, true));

        return $this->command($request, 'cash.fund-movements.confirm', $key, $result);
    }

    public function cancelMovement(Request $request, string $movement, CancelCashFundMovement $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, CashCloseHttpInput::cancelMovement($this->body($request, true), $movement));

        return $this->command($request, 'cash.fund-movements.cancel', $key, $result);
    }

    /** @return array<string,mixed> */
    private function body(Request $request, bool $keyValidated = false): array
    {
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();
        if ($keyValidated) {
            unset($body['request_key']);
        }

        return $body;
    }

    /** @param array<string,mixed> $result */
    private function command(Request $request, string $operation, string $key, array $result): JsonResponse
    {
        return ApiResponse::command(new CommandContext($request->user()->id, $operation, $key, $result['site_id']), $result);
    }
}
