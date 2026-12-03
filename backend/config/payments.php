<?php

declare(strict_types=1);

$crmPaymentsEnabled = filter_var(env('CRM_PAYMENTS_ENABLED', false), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
if ($crmPaymentsEnabled === null) {
    throw new InvalidArgumentException('CRM_PAYMENTS_ENABLED phải là giá trị boolean.');
}

return [
    // Financial operations stay disabled until the B19 activation checks pass.
    'enabled' => $crmPaymentsEnabled,
];
