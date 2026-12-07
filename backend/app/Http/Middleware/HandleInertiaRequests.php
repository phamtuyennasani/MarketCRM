<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Support\Crm\DirectReceiptCreateAccess;
use App\Support\Crm\Screens;
use App\Support\Crm\StockAdjustmentCreateAccess;
use Closure;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'status' => fn () => $request->session()->get('status'),
            'directReceiptCreateUrl' => fn () => $request->user() instanceof User && app(DirectReceiptCreateAccess::class)->canEnter($request->user())
                ? '/crm/goods-receipts/create' : null,
            'stockAdjustmentCreateUrl' => fn () => $request->user() instanceof User && app(StockAdjustmentCreateAccess::class)->canEnter($request->user())
                ? '/crm/stock-adjustments/create' : null,
            'navigation' => fn () => $request->user() instanceof User ? app(Screens::class)->navigation($request->user(), app(Access::class)) : [],
        ];
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
