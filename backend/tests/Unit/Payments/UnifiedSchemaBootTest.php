<?php

namespace Tests\Unit\Payments;

use App\Modules\Payments\PaymentInformationService;
use App\Modules\Payments\Refunds\Services\SaleReturnFinancialService;
use App\Modules\Payments\ShiftCashOpeningService;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class UnifiedSchemaBootTest extends TestCase
{
    public function test_legacy_environment_values_cannot_disable_financial_services_or_routes(): void
    {
        $parent = realpath(sys_get_temp_dir());
        $this->assertNotFalse($parent);
        $directory = $parent.'/marketcrm-single-schema-'.bin2hex(random_bytes(12));
        foreach (['cache', 'storage/logs', 'storage/framework/views'] as $path) {
            mkdir($directory.'/'.$path, 0700, true);
        }
        $environment = ['APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('s', 32)),
            'CRM_SCHEMA_PROFILE' => 'core', 'CRM_PAYMENTS_ENABLED' => 'false', 'DB_CONNECTION' => 'mysql',
            'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_DATABASE' => 'offline', 'DB_USERNAME' => 'offline', 'DB_PASSWORD' => '',
            'DB_URL' => '', 'DB_SOCKET' => '', 'LARAVEL_STORAGE_PATH' => $directory.'/storage', 'VIEW_COMPILED_PATH' => $directory.'/storage/framework/views'];
        foreach (['CONFIG', 'SERVICES', 'PACKAGES', 'ROUTES', 'EVENTS'] as $name) {
            $environment['APP_'.$name.'_CACHE'] = $directory.'/cache/'.strtolower($name).'.php';
        }
        try {
            $process = new Process([PHP_BINARY, 'tests/Support/Payments/UnifiedSchemaBootFixture.php'], dirname(__DIR__, 3), $environment, timeout: 60);
            $process->run();
            $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
            $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertFalse($result['has_profile_selector']);
            $this->assertTrue($result['finance_category']);
            $this->assertSame(PaymentInformationService::class, $result['payment_service']);
            $this->assertSame(ShiftCashOpeningService::class, $result['shift_opening']);
            $this->assertSame(SaleReturnFinancialService::class, $result['return_bridge']);
            foreach (['api/v1/customer-accounts', 'api/v1/payment-receipts', 'api/v1/cash-sessions', 'api/v1/receivable-cutovers', 'api/v1/refund-obligations'] as $uri) {
                $this->assertContains($uri, $result['routes']);
            }
        } finally {
            $resolved = realpath($directory);
            $this->assertNotFalse($resolved);
            $this->assertSame(strtolower(str_replace('\\', '/', $directory)), strtolower(str_replace('\\', '/', $resolved)));
            (new Filesystem)->deleteDirectory($resolved);
        }
    }
}
