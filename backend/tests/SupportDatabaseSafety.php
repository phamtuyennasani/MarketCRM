<?php

namespace Tests;

use App\Support\Database\TestDatabaseGuard;

trait SupportDatabaseSafety
{
    protected function setUpTraits()
    {
        app(TestDatabaseGuard::class)->assertSafe();

        return parent::setUpTraits();
    }
}
