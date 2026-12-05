<?php

namespace Tests\Support\Legacy;

use App\Models\Customer;
use App\Models\User;
use App\Modules\Payments\Contracts\CustomerFinancialInitialization;
use App\Modules\Payments\CustomerCreationFinancialContext;
use App\Support\Commands\CommandContext;

/** Core must not instantiate financial models or probe for financial tables. */
final class LegacyCustomerFinancialInitialization implements CustomerFinancialInitialization
{
    public function beforeCreate(User $actor, ?string $siteId, CommandContext $command): CustomerCreationFinancialContext
    {
        return new CustomerCreationFinancialContext;
    }

    public function afterCreate(User $actor, Customer $customer, CustomerCreationFinancialContext $observation, CommandContext $command): void {}
}
