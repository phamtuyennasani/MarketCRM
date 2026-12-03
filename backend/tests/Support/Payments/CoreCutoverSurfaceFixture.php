<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Payments\Contracts\ShiftCashOpening;
use App\Modules\Payments\Cutover\Queries\CutoverQuery;
use App\Support\Errors\DomainError;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$queries = [];
DB::listen(static function (QueryExecuted $event) use (&$queries): void {
    $queries[] = $event->sql;
});
$routes = [];
foreach ($app->make('router')->getRoutes() as $route) {
    if (str_contains($route->uri(), 'receivable-cutovers')) {
        $routes[] = $route->uri();
    }
}
$actor = new User;
$actor->id = '10000000-0000-4000-8000-000000000001';
$id = '10000000-0000-4000-8000-000000000002';
$query = $app->make(CutoverQuery::class);
$codes = [];
foreach ([fn () => $query->show($actor, $id), fn () => $query->listing($actor, ['site_id' => $id], PageParameters::fromArray([]))] as $read) {
    try {
        $read();
        $codes[] = 'UNEXPECTED_READ';
    } catch (DomainError $error) {
        $codes[] = $error->errorCode;
    }
}
echo json_encode(['profile' => config('crm.schema_profile'), 'routes' => $routes, 'queries' => $queries, 'codes' => $codes,
    'bridge' => get_class($app->make(ShiftCashOpening::class))], JSON_THROW_ON_ERROR);
