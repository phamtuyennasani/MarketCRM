<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;

final class CountingAccountMembershipTest extends CashCloseCommandTestCase
{
    #[DataProvider('runtimeStates')]
    public function test_native_customer_cannot_add_an_account_while_site_cutoff_is_frozen(bool $enabled): void
    {
        $this->prepareCheckout();
        $this->beginCashCount();
        config(['payments.enabled' => $enabled]);
        $before = $this->rowDigests();
        try {
            app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Customers,
                ['code' => 'FROZEN-CUSTOMER', 'name' => 'Khách tạo trong lúc đếm', 'type' => 'WHOLESALE'], 'counting-customer', siteId: $this->site->id);
            $this->fail('The frozen account set was changed.');
        } catch (DomainError $error) {
            $this->assertSame('SHIFT_COUNTING', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public static function runtimeStates(): iterable
    {
        yield 'runtime enabled' => [true];
        yield 'runtime subsequently disabled' => [false];
    }
}
