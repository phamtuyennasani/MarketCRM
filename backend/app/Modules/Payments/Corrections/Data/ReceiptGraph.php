<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Data;

final readonly class ReceiptGraph
{
    /**
     * @param  array<string,mixed>  $original
     * @param  array<string,mixed>|null  $root
     * @param  array<array-key,array<string,mixed>>  $corrections
     * @param  array<array-key,array<string,mixed>>  $postings
     * @param  array<array-key,array<string,mixed>>  $segments
     * @param  array<array-key,array<string,mixed>>  $effects
     * @param  array<array-key,array<string,mixed>>  $refundSources
     * @param  array<array-key,array<string,mixed>>  $obligations
     * @param  array<array-key,array<string,mixed>>  $entries
     * @param  array<array-key,array<string,mixed>>  $requests
     * @param  array<array-key,array<string,mixed>>  $accounts
     */
    public function __construct(public array $original, public ?array $root = null, public array $corrections = [],
        public array $postings = [], public array $segments = [], public array $effects = [], public array $refundSources = [],
        public array $obligations = [], public array $entries = [], public array $requests = [], public array $accounts = []) {}
}
