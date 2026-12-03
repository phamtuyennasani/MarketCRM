<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Payments\Refunds\Notifications\RefundNotifications;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$application = require dirname(__DIR__, 3).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();
$queries = [];
DB::listen(static function (QueryExecuted $event) use (&$queries): void {
    $queries[] = $event->sql;
});
$names = [];
foreach ($application->make('router')->getRoutes() as $route) {
    if (str_contains($route->uri(), 'refund-') || str_contains($route->uri(), 'financial-resolution')) {
        $names[] = $route->getName();
    }
}
$user = new User;
$user->id = '10000000-0000-4000-8000-000000000001';
$id = '10000000-0000-4000-8000-000000000002';
$query = $application->make(RefundQuery::class);
$codes = [];
foreach ([fn () => $query->resolutions($user, []), fn () => $query->resolution($user, $id),
    fn () => $query->registration($user, 'RETURN', $id), fn () => $query->obligations($user, []),
    fn () => $query->obligation($user, $id), fn () => $query->intent($user, $id, $id),
    fn () => $query->intentForCrm($user, $id)] as $read) {
    try {
        $read();
        $codes[] = 'UNEXPECTED_READ';
    } catch (DomainError $error) {
        $codes[] = $error->errorCode;
    }
}
$registry = $application->make(SourceRegistry::class);
echo json_encode(['profile' => config('crm.schema_profile'), 'routes' => $names, 'queries' => $queries, 'codes' => $codes,
    'bridge' => get_class($application->make(SaleReturnFinancialBridge::class)),
    'finance_category' => in_array('finance', config('notifications.categories'), true),
    'notifications' => array_map(fn (string $type): bool => $registry->find($type) !== null,
        [RefundNotifications::REQUESTED, RefundNotifications::APPROVED, RefundNotifications::AVAILABLE])], JSON_THROW_ON_ERROR);
