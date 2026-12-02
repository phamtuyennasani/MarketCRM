<?php

namespace App\Modules\Notifications\Sources;

use InvalidArgumentException;

final class SourceRegistry
{
    /** @var array<string, SourceResolver> */
    private array $resolvers = [];

    public function register(string $type, SourceResolver $resolver): void
    {
        if (isset($this->resolvers[$type])) {
            throw new InvalidArgumentException('Notification source already registered: '.$type);
        }
        $this->resolvers[$type] = $resolver;
    }

    public function find(string $type): ?SourceResolver
    {
        return $this->resolvers[$type] ?? null;
    }

    public function require(string $type): SourceResolver
    {
        return $this->find($type) ?? throw new InvalidArgumentException('Notification source is not enabled: '.$type);
    }
}
