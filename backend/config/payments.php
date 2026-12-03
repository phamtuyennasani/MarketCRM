<?php

declare(strict_types=1);

$crmPaymentsEnabled = filter_var(env('CRM_PAYMENTS_ENABLED', true), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
if ($crmPaymentsEnabled === null) {
    throw new InvalidArgumentException('CRM_PAYMENTS_ENABLED phải là giá trị boolean.');
}

return [
    // Operational stop switch; all financial schema and services are always installed.
    'enabled' => $crmPaymentsEnabled,
];
