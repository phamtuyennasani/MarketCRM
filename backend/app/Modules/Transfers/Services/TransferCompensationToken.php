<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\TransferCompensation;
use App\Models\User;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;

final class TransferCompensationToken
{
    public function __construct(private CanonicalPayload $payloads, private Clock $clock) {}

    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    public function snapshot(TransferCompensation $case, array $facts): array
    {
        $shifts = [];
        $confirmations = [];
        foreach (['SOURCE', 'DESTINATION'] as $endpoint) {
            $shift = $facts['shifts'][$endpoint];
            $confirmation = $facts['confirmations'][$endpoint];
            $shifts[$endpoint] = $shift === null ? null : $shift->only(['id', 'site_id', 'business_period_id', 'status', 'version', 'operating_mode']);
            $confirmations[$endpoint] = $confirmation === null ? null : $confirmation->only(['id', 'sequence', 'confirmed_by', 'plan_version', 'basis_fingerprint']);
        }

        return ['schema' => 1, 'compensation_id' => $case->id, 'version' => $case->version, 'plan_version' => $case->plan_version,
            'source_fingerprint' => $facts['source_fingerprint'], 'destination_fingerprint' => $facts['destination_fingerprint'],
            'source_facts' => $facts['source_facts'], 'destination_facts' => $facts['destination_facts'],
            'confirmations' => $confirmations, 'shifts' => $shifts, 'buckets' => $facts['buckets'],
            'chain' => $facts['chain'], 'wait_reasons' => $facts['wait_reasons']];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{preview_token: string, expires_at: string}
     */
    public function issue(User $actor, TransferCompensation $case, string $siteId, array $snapshot): array
    {
        $now = $this->clock->now();
        $expires = $now->modify('+300 seconds');
        $claims = ['schema' => 1, 'actor' => $actor->id, 'case' => $case->id, 'site' => $siteId, 'version' => $case->version,
            'issued' => $now->getTimestamp(), 'expires' => $expires->getTimestamp(), 'snapshot' => $this->payloads->hash($snapshot)];

        return ['preview_token' => Crypt::encryptString(json_encode($claims, JSON_THROW_ON_ERROR)), 'expires_at' => $expires->format('Y-m-d\\TH:i:s.u\\Z')];
    }

    /** Verify intent/TTL before inspecting current readiness. */
    public function intent(User $actor, TransferCompensation $case, string $siteId, string $token): string
    {
        try {
            $claims = json_decode(Crypt::decryptString($token), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->invalid();
        }
        $now = $this->clock->now()->getTimestamp();
        if (! is_array($claims) || count($claims) !== 8 || ($claims['schema'] ?? null) !== 1 || ($claims['actor'] ?? null) !== $actor->id
            || ($claims['case'] ?? null) !== $case->id || ($claims['site'] ?? null) !== $siteId || ($claims['version'] ?? null) !== $case->version
            || ! is_int($claims['issued'] ?? null) || ! is_int($claims['expires'] ?? null) || ! is_string($claims['snapshot'] ?? null)
            || preg_match('/\\A[a-f0-9]{64}\\z/D', $claims['snapshot']) !== 1
            || $claims['expires'] - $claims['issued'] !== 300 || $claims['issued'] > $now) {
            throw $this->invalid();
        }
        if ($claims['expires'] <= $now) {
            throw new DomainError('TRANSFER_COMPENSATION_PREVIEW_EXPIRED', 'Bản xem trước đã hết hạn. Hãy kiểm tra lại hồ sơ.');
        }

        return $claims['snapshot'];
    }

    /** @param array<string, mixed> $snapshot */
    public function current(string $expectedHash, array $snapshot): void
    {
        if (! hash_equals($expectedHash, $this->payloads->hash($snapshot))) {
            throw new DomainError('TRANSFER_COMPENSATION_PREVIEW_CHANGED', 'Căn cứ hoặc ca ghi sổ đã thay đổi. Hãy xem lại chuỗi bút ghi trước khi áp dụng.');
        }
    }

    private function invalid(): DomainError
    {
        return new DomainError('TRANSFER_COMPENSATION_PREVIEW_INVALID', 'Bản xem trước không khớp người, hồ sơ hoặc điểm thao tác.');
    }
}
