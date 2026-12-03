<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Sales\Data\SaleData;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;

final class SalePreviewToken
{
    public function __construct(private Clock $clock, private CanonicalPayload $payloads) {}

    /** @param array<string, mixed> $snapshot
     * @param  array<string, mixed>|null  $settlement
     * @param  array<string, mixed>|null  $contextFacts
     * @return array{preview_token: string, expires_at: string}
     */
    public function issue(User $actor, SaleData $data, array $snapshot, ?array $settlement = null, ?array $contextFacts = null): array
    {
        $now = $this->clock->now();
        $expires = $now->modify('+300 seconds');
        $claims = ['schema' => $settlement === null ? 1 : 2, 'actor' => $actor->id, 'site' => $data->siteId, 'shift' => $data->shiftId,
            'cart' => $this->payloads->hash($data->payload()), 'stock' => $this->payloads->hash($snapshot),
            'issued' => $now->getTimestamp(), 'expires' => $expires->getTimestamp()];
        if ($settlement !== null) {
            if ($contextFacts === null) {
                throw new \LogicException('Money token requires separate context facts.');
            }
            $claims['settlement'] = $this->payloads->hash($settlement);
            $claims['context'] = $this->payloads->hash($contextFacts);
        }

        return ['preview_token' => Crypt::encryptString(json_encode($claims, JSON_THROW_ON_ERROR)), 'expires_at' => $expires->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** Validate inside the new-command handler only; historical replay bypasses expiry and stock checks.
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>|null  $settlement
     * @param  array<string, mixed>|null  $contextFacts
     */
    public function confirm(User $actor, SaleData $data, array $snapshot, ?array $settlement = null, ?array $contextFacts = null): string
    {
        try {
            $claims = json_decode(Crypt::decryptString($data->previewToken ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->invalid();
        }
        if (! is_array($claims) || count($claims) !== ($settlement === null ? 8 : 10) || ($claims['schema'] ?? null) !== ($settlement === null ? 1 : 2)
            || ($claims['actor'] ?? null) !== $actor->id || ($claims['site'] ?? null) !== $data->siteId || ($claims['shift'] ?? null) !== $data->shiftId
            || ! is_string($claims['cart'] ?? null) || ! is_string($claims['stock'] ?? null)
            || ! is_int($claims['issued'] ?? null) || ! is_int($claims['expires'] ?? null)
            || $claims['expires'] - $claims['issued'] !== 300 || $claims['issued'] > $this->clock->now()->getTimestamp()
            || ! hash_equals($claims['cart'], $this->payloads->hash($data->payload()))) {
            throw $this->invalid();
        }
        if ($settlement !== null && ! is_string($claims['settlement'] ?? null)) {
            throw $this->invalid();
        }
        if ($settlement !== null) {
            if ($contextFacts === null) {
                throw new \LogicException('Money confirmation requires separate context facts.');
            }
            $this->confirmContext($actor, $data, $contextFacts);
        }
        if ($claims['expires'] <= $this->clock->now()->getTimestamp()) {
            throw new DomainError('SALE_PREVIEW_EXPIRED', 'Bản phân bổ đã hết hạn. Hãy xem lại trước khi xác nhận bán.');
        }
        if (! hash_equals($claims['stock'], $this->payloads->hash($snapshot))) {
            if ($settlement !== null) {
                throw $this->stale();
            }
            throw new DomainError('STOCK_CHANGED', 'Tồn hoặc phân bổ FIFO đã thay đổi. Hãy xem lại lô và tiền trước khi xác nhận.');
        }

        if ($settlement !== null && ! hash_equals($claims['settlement'], $this->payloads->hash($settlement))) {
            throw $this->stale();
        }

        return $this->payloads->hash(['cart' => $claims['cart'], 'stock' => $claims['stock'],
            ...($settlement === null ? [] : ['settlement' => $claims['settlement']])]);
    }

    private function stale(): DomainError
    {
        return new DomainError('SETTLEMENT_PREVIEW_STALE', 'Tồn, tài khoản hoặc phiên quỹ đã thay đổi. Giữ nội dung và xác nhận lại bản tính mới.');
    }

    /** Validate locked account/session facts before deriving amounts. A stale
     * balance that would now overflow must still request explicit reconfirmation.
     *
     * @param  array<string,mixed>  $contextFacts
     */
    public function confirmContext(User $actor, SaleData $data, array $contextFacts): void
    {
        try {
            $claims = json_decode(Crypt::decryptString($data->previewToken ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->invalid();
        }
        if (! is_array($claims) || count($claims) !== 10 || ($claims['schema'] ?? null) !== 2
            || ($claims['actor'] ?? null) !== $actor->id || ($claims['site'] ?? null) !== $data->siteId || ($claims['shift'] ?? null) !== $data->shiftId
            || ! is_string($claims['cart'] ?? null) || ! is_string($claims['stock'] ?? null) || ! is_string($claims['settlement'] ?? null)
            || ! is_string($claims['context'] ?? null) || ! is_int($claims['issued'] ?? null) || ! is_int($claims['expires'] ?? null)
            || $claims['expires'] - $claims['issued'] !== 300 || $claims['issued'] > $this->clock->now()->getTimestamp()
            || ! hash_equals($claims['cart'], $this->payloads->hash($data->payload()))) {
            throw $this->invalid();
        }
        if ($claims['expires'] <= $this->clock->now()->getTimestamp()) {
            throw new DomainError('SALE_PREVIEW_EXPIRED', 'Bản tính đã hết hạn. Hãy xem lại trước khi xác nhận.');
        }
        if (! hash_equals($claims['context'], $this->payloads->hash($contextFacts))) {
            throw $this->stale();
        }
    }

    private function invalid(): DomainError
    {
        return new DomainError('SALE_PREVIEW_INVALID', 'Bản phân bổ không khớp người, điểm, ca hoặc nội dung bán. Hãy xem lại trước khi xác nhận.');
    }
}
