<?php

declare(strict_types=1);

namespace Tests\Concurrency\Payments\Checkout;

use Closure;
use PDOException;
use PDOStatement;

/** Observes actual server failures before Laravel wraps them; never manufactures one. */
final class ObservedStatement extends PDOStatement
{
    protected function __construct(private Closure $failed) {}

    public function execute(?array $params = null): bool
    {
        try {
            return parent::execute($params);
        } catch (PDOException $error) {
            ($this->failed)((int) ($error->errorInfo[1] ?? 0), $this->queryString);
            throw $error;
        }
    }
}
