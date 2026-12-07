<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\DirectReceiptCreateReadModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class DirectReceiptCreateController extends Controller
{
    public function __construct(private readonly OfficeSiteScope $office, private readonly DirectReceiptCreateReadModel $receipts) {}

    public function show(Request $request): Response
    {
        $values = $this->query($request, false);
        $actor = $this->office->actor($request);
        try {
            $page = $this->receipts->page($actor, $values['site_id'] ?? null);
        } catch (AuthorizationException $error) {
            abort(403, $error->getMessage());
        }

        return Inertia::render('Crm/DirectReceipt', ['user' => $actor->only(['id', 'name', 'username']), ...$page]);
    }

    public function options(Request $request): JsonResponse
    {
        $values = $this->query($request, true);
        try {
            $data = $this->receipts->options($this->office->actor($request), $values['site_id']);
        } catch (AuthorizationException $error) {
            abort(403, $error->getMessage());
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function delivery(Request $request): JsonResponse
    {
        $values = $this->query($request, true, true);
        try {
            $data = $this->receipts->delivery($this->office->actor($request), $values['site_id'], $values['delivery_ref']);
        } catch (AuthorizationException $error) {
            abort(403, $error->getMessage());
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string,string> */
    private function query(Request $request, bool $required, bool $delivery = false): array
    {
        foreach (array_keys($request->query()) as $field) {
            if (! in_array($field, $delivery ? ['site_id', 'delivery_ref'] : ['site_id'], true)) {
                throw ValidationException::withMessages([$field => 'Biểu mẫu nhập trực tiếp không nhận trường truy vấn này.']);
            }
        }
        $values = Validator::make($request->query(), ['site_id' => [$required ? 'required' : 'nullable', 'uuid'],
            ...($delivery ? ['delivery_ref' => ['required', 'string', 'max:120', 'regex:/\A[\x21-\x7e]{1,120}\z/D']] : [])])->validate();
        if (isset($values['site_id'])) {
            $values['site_id'] = strtolower($values['site_id']);
        } else {
            unset($values['site_id']);
        }

        return $values;
    }
}
