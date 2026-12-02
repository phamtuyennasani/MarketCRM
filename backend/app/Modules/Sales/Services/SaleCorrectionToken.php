<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Sales\Data\SaleCorrectionData;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;

final class SaleCorrectionToken
{
    public function __construct(private Clock $clock, private CanonicalPayload $payloads) {}

    /** @param array<string, mixed> $data
     * @param  array<string, mixed>  $snapshot
     * @return array{preview_token: string, expires_at: string}
     */
    public function issue(User $actor, string $saleId, string $kind, array $data, array $snapshot): array
    {
        $now = $this->clock->now();
        $expires = $now->modify('+300 seconds');
        $claims = ['schema' => 1, 'actor' => $actor->id, 'sale' => $saleId, 'kind' => $kind,
            'input' => $this->payloads->hash(SaleCorrectionData::previewPayload($data)), 'source' => $this->payloads->hash($snapshot),
            'issued' => $now->getTimestamp(), 'expires' => $expires->getTimestamp()];

        return ['preview_token' => Crypt::encryptString(json_encode($claims, JSON_THROW_ON_ERROR)), 'expires_at' => $expires->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** New command handler only. Historical replay must not re-check token or current state.
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $snapshot
     */
    public function confirm(User $actor, string $saleId, string $kind, array $data, array $snapshot): void
    {
        try {
            $claims = json_decode(Crypt::decryptString($data['preview_token'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->invalid();
        }
        $now = $this->clock->now()->getTimestamp();
        if (! is_array($claims) || count($claims) !== 8 || ($claims['schema'] ?? null) !== 1 || ($claims['actor'] ?? null) !== $actor->id
            || ($claims['sale'] ?? null) !== $saleId || ($claims['kind'] ?? null) !== $kind || ! is_string($claims['input'] ?? null) || ! is_string($claims['source'] ?? null)
            || ! is_int($claims['issued'] ?? null) || ! is_int($claims['expires'] ?? null) || $claims['expires'] - $claims['issued'] !== 300 || $claims['issued'] > $now
            || ! hash_equals($claims['input'], $this->payloads->hash(SaleCorrectionData::previewPayload($data)))) {
            throw $this->invalid();
        }
        if ($claims['expires'] <= $now) {
            throw new DomainError('SALE_CORRECTION_PREVIEW_EXPIRED', 'Bản xem trước đã hết hạn. Hãy xem lại trước khi xác nhận.');
        }
        if (! hash_equals($claims['source'], $this->payloads->hash($snapshot))) {
            throw new DomainError('SALE_CORRECTION_CHANGED', 'Đơn, lượng đã trả hoặc phiên giá đã thay đổi. Hãy xem lại trước khi xác nhận.');
        }
    }

    private function invalid(): DomainError
    {
        return new DomainError('SALE_CORRECTION_PREVIEW_INVALID', 'Bản xem trước không khớp người, đơn hoặc nội dung yêu cầu.');
    }
}
