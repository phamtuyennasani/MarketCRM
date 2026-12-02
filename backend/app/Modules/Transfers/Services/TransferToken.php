<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\User;
use App\Modules\Transfers\Data\TransferData;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;

final class TransferToken
{
    public function __construct(private Clock $clock, private CanonicalPayload $payloads) {}

    /** @param array<string, mixed> $data
     * @param  array<string, mixed>  $snapshot
     * @return array{preview_token: string, expires_at: string}
     */
    public function issue(User $actor, string $id, string $kind, array $data, array $snapshot): array
    {
        $now = $this->clock->now();
        $expiry = $now->modify('+300 seconds');
        $claims = ['schema' => 1, 'actor' => $actor->id, 'transfer' => $id, 'kind' => $kind,
            'input' => $this->payloads->hash(TransferData::previewPayload($data)), 'source' => $this->payloads->hash($snapshot),
            'issued' => $now->getTimestamp(), 'expires' => $expiry->getTimestamp()];

        return ['preview_token' => Crypt::encryptString(json_encode($claims, JSON_THROW_ON_ERROR)), 'expires_at' => $expiry->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** Only call from a new handler, after CommandRunner's historical replay.
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $snapshot
     */
    public function confirm(User $actor, string $id, string $kind, array $data, array $snapshot): void
    {
        try {
            $claims = json_decode(Crypt::decryptString($data['preview_token'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->invalid();
        }
        $now = $this->clock->now()->getTimestamp();
        if (! is_array($claims) || count($claims) !== 8 || ($claims['schema'] ?? null) !== 1 || ($claims['actor'] ?? null) !== $actor->id
            || ($claims['transfer'] ?? null) !== $id || ($claims['kind'] ?? null) !== $kind
            || ! is_string($claims['input'] ?? null) || ! is_string($claims['source'] ?? null)
            || ! is_int($claims['issued'] ?? null) || ! is_int($claims['expires'] ?? null)
            || $claims['expires'] - $claims['issued'] !== 300 || $claims['issued'] > $now
            || ! hash_equals($claims['input'], $this->payloads->hash(TransferData::previewPayload($data)))) {
            throw $this->invalid();
        }
        if ($claims['expires'] <= $now) {
            throw new DomainError('TRANSFER_PREVIEW_EXPIRED', 'Bản xem trước đã hết hạn. Hãy kiểm tra lại trước khi xác nhận.');
        }
        if (! hash_equals($claims['source'], $this->payloads->hash($snapshot))) {
            throw new DomainError('TRANSFER_CHANGED', 'Phiếu, lượng tự do hoặc ca đã thay đổi. Hãy xem lại bản phân bổ.');
        }
    }

    private function invalid(): DomainError
    {
        return new DomainError('TRANSFER_PREVIEW_INVALID', 'Bản xem trước không khớp người, phiếu hoặc nội dung xác nhận.');
    }
}
