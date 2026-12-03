<?php

namespace App\Modules\Payments\Contracts;

use App\Models\Customer;
use App\Models\User;
use App\Modules\Payments\CustomerCreationFinancialContext;
use App\Support\Commands\CommandContext;

interface CustomerFinancialInitialization
{
    public function beforeCreate(User $actor, ?string $siteId, CommandContext $command): CustomerCreationFinancialContext;

    public function afterCreate(User $actor, Customer $customer, CustomerCreationFinancialContext $observation, CommandContext $command): void;
}
