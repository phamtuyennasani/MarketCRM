<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Payments\CashClose\Notifications\CashHandoverNotifications;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;
use App\Modules\Payments\CashClose\Queries\CashFundMovementQuery;
use App\Modules\Payments\Contracts\ShiftCashLifecycle;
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
$routes = [];
foreach ($application->make('router')->getRoutes() as $route) {
    if (preg_match('/cash-count|cash-handover|cash-fund-movement/', $route->uri())) {
        $routes[] = $route->getName();
    }
}
$user = new User;
$user->id = '10000000-0000-4000-8000-000000000001';
$id = '10000000-0000-4000-8000-000000000002';
$query = $application->make(CashCloseQuery::class);
$movements = $application->make(CashFundMovementQuery::class);
$codes = [];
foreach ([fn () => $query->counts($user, []), fn () => $query->count($user, $id), fn () => $query->shift($user, $id),
    fn () => $query->handovers($user, []), fn () => $query->handover($user, $id), fn () => $query->line($user, $id),
    fn () => $movements->index($user, []), fn () => $movements->show($user, $id), fn () => $movements->creation($user, $id)] as $read) {
    try {
        $read();
        $codes[] = 'UNEXPECTED_READ';
    } catch (DomainError $error) {
        $codes[] = $error->errorCode;
    }
}
$registry = $application->make(SourceRegistry::class);
echo json_encode(['profile' => config('crm.schema_profile'), 'routes' => $routes, 'queries' => $queries, 'codes' => $codes,
    'bridge' => get_class($application->make(ShiftCashLifecycle::class)),
    'notifications' => array_map(fn (string $type): bool => $registry->find($type) !== null, CashHandoverNotifications::TYPES)], JSON_THROW_ON_ERROR);
