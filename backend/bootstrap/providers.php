<?php

use App\Providers\AppServiceProvider;
use App\Providers\CrmServiceProvider;
use App\Providers\DomainServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    DomainServiceProvider::class,
    CrmServiceProvider::class,
    FortifyServiceProvider::class,
];
