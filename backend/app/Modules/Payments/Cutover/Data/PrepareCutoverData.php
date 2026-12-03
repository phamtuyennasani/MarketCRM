<?php

declare(strict_types=1);

namespace App\Modules\Payments\Cutover\Data;

final readonly class PrepareCutoverData
{
    /** @param array{site_id:string,code:string,proposed_cutoff_at:?string,source_note:string} $values */
    private function __construct(public array $values) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $v = CutoverInput::fields($input, ['site_id', 'code', 'source_note'], ['proposed_cutoff_at' => null]);
        $code = CutoverInput::text($v['code'], 64);

        return new self(['site_id' => CutoverInput::uuid($v['site_id']), 'code' => $code,
            'proposed_cutoff_at' => CutoverInput::timestamp($v['proposed_cutoff_at']), 'source_note' => CutoverInput::text($v['source_note'])]);
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->values;
    }
}
