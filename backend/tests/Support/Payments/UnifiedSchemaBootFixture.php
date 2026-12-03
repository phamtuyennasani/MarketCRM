<?php

declare(strict_types=1);

use App\Modules\Payments\Contracts\PaymentInformation;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Payments\Contracts\ShiftCashOpening;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\DatabaseManager;

$root = dirname(__DIR__, 3);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->resolving('db', static function (DatabaseManager $manager): void {
    foreach (['mysql', 'mysql_report', 'mariadb', 'pgsql', 'sqlite', 'sqlsrv'] as $driver) {
        $manager->extend($driver, static function (): never {
            throw new RuntimeException('Boot inspection must not access a database.');
        });
    }
});
$app->make(Kernel::class)->bootstrap();
$routes = [];
foreach ($app->make('router')->getRoutes() as $route) {
    $routes[] = $route->uri();
}
echo json_encode([
    'has_profile_selector' => config()->has('crm.schema_profile'),
    'finance_category' => in_array('finance', config('notifications.categories'), true),
    'routes' => $routes,
    'payment_service' => app(PaymentInformation::class)::class,
    'shift_opening' => app(ShiftCashOpening::class)::class,
    'return_bridge' => app(SaleReturnFinancialBridge::class)::class,
], JSON_THROW_ON_ERROR);
