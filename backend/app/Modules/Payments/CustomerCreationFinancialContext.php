<?php

namespace App\Modules\Payments;

/** An observation made before native customer persistence, not an inferred timestamp. */
final readonly class CustomerCreationFinancialContext
{
    public function __construct(
        public ?string $siteId = null,
        public string $state = 'NONE',
        public ?string $batchId = null,
        public ?string $epochId = null,
        public ?string $commandId = null,
    ) {}
}
