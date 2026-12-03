<?php

declare(strict_types=1);

namespace App\Modules\Payments\Cutover\Data;

final readonly class FreezeLegacyData
{
    /** @param array<string,mixed> $values */
    private function __construct(public array $values) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $v = CutoverInput::fields($input, ['site_id', 'cutover_batch_id', 'expected_batch_version', 'expected_setting_version',
            'legacy_shift_id', 'legacy_close_snapshot_id', 'expected_basis_fingerprint']);
        foreach (['site_id', 'cutover_batch_id', 'legacy_shift_id', 'legacy_close_snapshot_id'] as $field) {
            $v[$field] = CutoverInput::uuid($v[$field]);
        }
        foreach (['expected_batch_version', 'expected_setting_version'] as $field) {
            $v[$field] = CutoverInput::version($v[$field]);
        }
        $v['expected_basis_fingerprint'] = CutoverInput::fingerprint($v['expected_basis_fingerprint']);

        return new self($v);
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->values;
    }
}
