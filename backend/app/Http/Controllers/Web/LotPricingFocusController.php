<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\LotPricingAccess;
use App\Support\Crm\LotPricingFilters;
use App\Support\Crm\LotPricingReadModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Resolve a receipt's exact lot into the existing authorized pricing editor. No write occurs here. */
final class LotPricingFocusController extends Controller
{
    public function __construct(private readonly OfficeSiteScope $office, private readonly LotPricingAccess $access,
        private readonly LotPricingFilters $filters, private readonly LotPricingReadModel $pricing) {}

    public function __invoke(Request $request, string $lot): Response
    {
        foreach (array_keys($request->query()) as $key) {
            if ($key !== 'site_id') {
                throw ValidationException::withMessages([$key => 'Liên kết giá lô chỉ nhận sạp của phiếu nhập.']);
            }
        }
        $values = Validator::make(['lot' => $lot, 'site_id' => $request->query('site_id')],
            ['lot' => ['required', 'uuid'], 'site_id' => ['required', 'uuid']])->validate();
        $lot = strtolower($values['lot']);
        $site = strtolower($values['site_id']);
        $actor = $this->office->actor($request);

        try {
            $data = $this->pricing->read($actor, $this->filters->parse(['site_id' => $site, 'status' => 'ALL', 'include_sold_out' => true]), true);
            $rows = $data['_export_rows'];
            $index = array_search($lot, array_column($rows, 'id'), true);
            if (! is_int($index)) {
                abort(404, 'Lô không còn trong phạm vi giá tại sạp này.');
            }
            if (! $rows[$index]['cost_available'] || ! $rows[$index]['permissions']['cost']) {
                throw new AuthorizationException('Chưa có quyền hoặc đủ bằng chứng để nhập giá vốn cho lô này.');
            }
            $query = [...$data['filters'], 'page' => intdiv($index, 4) + 1, 'history_page' => 1];
            $url = '/crm/lot-costs?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986).'#lot-'.$lot.'-cost';
            $this->access->assertCurrent($actor, [$site], ['costs.manage' => [$site]]);
        } catch (AuthorizationException $error) {
            abort(403, $error->getMessage());
        }

        // Inertia must perform a document visit so the fragment survives the redirect;
        // the pricing page focuses the actual input only after its native rows load.
        return $request->header('X-Inertia') ? Inertia::location($url) : redirect()->to($url);
    }
}
