<?php

use App\Providers\AppServiceProvider;
use App\Providers\CrmServiceProvider;
use App\Providers\DomainServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\PaymentsServiceProvider;

return [
    AppServiceProvider::class,
    DomainServiceProvider::class,
    PaymentsServiceProvider::class,
    CrmServiceProvider::class,
    FortifyServiceProvider::class,
];
