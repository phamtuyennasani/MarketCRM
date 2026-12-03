<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Data;

use App\Support\Commands\CanonicalPayload;

final readonly class EffectiveReceiptSnapshot
{
    public string $fingerprint;

    public string $progressionFingerprint;

    /**
     * @param  array<string,mixed>  $body
     * @param  list<array<string,mixed>>  $currentObligations
     * @param  list<array<string,mixed>>  $progression
     */
    public function __construct(public array $body, public bool $persistedRoot = false, public array $currentObligations = [], public array $progression = [])
    {
        $this->fingerprint = (new CanonicalPayload)->hash($body);
        $this->progressionFingerprint = (new CanonicalPayload)->hash($progression);
    }

    /**
     * @return array<string,mixed>
     */
    public function manifest(): array
    {
        return [...$this->body, 'fingerprint' => $this->fingerprint];
    }
}
