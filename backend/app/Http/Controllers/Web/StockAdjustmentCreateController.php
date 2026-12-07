<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\StockAdjustmentCreateAccess;
use App\Support\Crm\StockAdjustmentCreateReadModel;
use App\Support\Crm\StockAdjustmentHistoryAccess;
use App\Support\Crm\StockAdjustmentHistoryReadModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class StockAdjustmentCreateController extends Controller
{
    public function __construct(private readonly OfficeSiteScope $office, private readonly StockAdjustmentCreateReadModel $stock) {}

    public function show(Request $request, StockAdjustmentCreateAccess $writer, StockAdjustmentHistoryAccess $reader,
        StockAdjustmentHistoryReadModel $history): Response|RedirectResponse
    {
        $values = $this->query($request, 'show');
        $actor = $this->office->actor($request);
        // A reader can resolve an already submitted, actor-owned command from
        // history even after write access is revoked. Never broaden the writer.
        if (! $writer->canEnter($actor)) {
            $scope = $reader->scope($actor, $values['site_id'] ?? null);
            $reader->assertCurrent($actor, $scope);

            return redirect('/crm/stock-adjustments'.(isset($values['site_id']) ? '?'.http_build_query(['site_id' => $values['site_id']]) : ''));
        }
        $reference = null;
        if (isset($values['reference_adjustment_id'])) {
            $parent = $history->detail($actor, $values['reference_adjustment_id']);
            if (isset($values['site_id']) && $values['site_id'] !== $parent['site_id']) {
                throw ValidationException::withMessages(['reference_adjustment_id' => 'Phiếu tham chiếu phải thuộc đúng sạp điều chỉnh.']);
            }
            $values['site_id'] = $parent['site_id'];
            $reference = ['id' => $parent['id'], 'code' => $parent['code'], 'site_id' => $parent['site_id']];
        }
        try {
            $page = $this->stock->page($actor, ['site_id' => $values['site_id'] ?? null, 'product_id' => $values['product_id'] ?? null,
                'condition' => $values['condition'] ?? 'SELLABLE', 'lot_id' => $values['lot_id'] ?? null]);
        } catch (AuthorizationException $error) {
            abort(403, $error->getMessage());
        }

        return Inertia::render('Crm/StockAdjustment', ['user' => $actor->only(['id', 'name', 'username']),
            'referenceAdjustment' => $reference, ...$page]);
    }

    public function options(Request $request): JsonResponse
    {
        return $this->data($request, 'options');
    }

    public function products(Request $request): JsonResponse
    {
        return $this->data($request, 'products');
    }

    public function reasons(Request $request): JsonResponse
    {
        return $this->data($request, 'reasons');
    }

    public function snapshot(Request $request): JsonResponse
    {
        return $this->data($request, 'snapshot');
    }

    private function data(Request $request, string $kind): JsonResponse
    {
        $values = $this->query($request, $kind);
        $actor = $this->office->actor($request);
        try {
            $data = match ($kind) {
                'options' => $this->stock->options($actor, $values['site_id'], $values['product_id'] ?? null),
                'snapshot' => $this->stock->snapshot($actor, $values['site_id'], $values['product_id'], $values['condition']),
                default => $this->stock->lookup($actor, ['site_id' => $values['site_id'], 'search' => $values['search'] ?? '',
                    'page' => (int) ($values['page'] ?? 1), 'per_page' => 20], $kind === 'reasons'),
            };
        } catch (AuthorizationException $error) {
            abort(403, $error->getMessage());
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string,mixed> */
    private function query(Request $request, string $kind): array
    {
        $allowed = match ($kind) {
            'show' => ['site_id', 'product_id', 'condition', 'lot_id', 'reference_adjustment_id'],
            'options' => ['site_id', 'product_id'],
            'snapshot' => ['site_id', 'product_id', 'condition'],
            default => ['site_id', 'search', 'page', 'per_page'],
        };
        foreach (array_keys($request->query()) as $field) {
            if (! in_array($field, $allowed, true)) {
                throw ValidationException::withMessages([$field => 'Biểu mẫu điều chỉnh tồn không nhận trường truy vấn này.']);
            }
        }
        $rules = ['site_id' => [$kind === 'show' ? 'nullable' : 'required', 'uuid']];
        if (in_array($kind, ['show', 'options', 'snapshot'], true)) {
            $rules['product_id'] = [$kind === 'snapshot' ? 'required' : 'nullable', 'uuid'];
        }
        if (in_array($kind, ['show', 'snapshot'], true)) {
            $rules['condition'] = [$kind === 'snapshot' ? 'required' : 'nullable', Rule::in(['SELLABLE', 'HOLD'])];
        }
        if ($kind === 'show') {
            $rules['lot_id'] = ['nullable', 'uuid'];
            $rules['reference_adjustment_id'] = ['nullable', 'uuid'];
        }
        if (in_array($kind, ['products', 'reasons'], true)) {
            $rules += ['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
                'per_page' => ['nullable', 'integer', Rule::in([20])]];
        }
        $values = Validator::make($request->query(), $rules)->validate();
        if (isset($values['lot_id']) && ! isset($values['product_id'])) {
            throw ValidationException::withMessages(['product_id' => 'Cần chọn sản phẩm của lô trước khi điều chỉnh.']);
        }
        foreach (['site_id', 'product_id', 'lot_id', 'reference_adjustment_id'] as $field) {
            if (isset($values[$field])) {
                $values[$field] = strtolower($values[$field]);
            }
        }
        if (array_key_exists('search', $values)) {
            $values['search'] = trim($values['search'] ?? '');
        }

        return $values;
    }
}
