<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Modules\Payments\Corrections\Support\CorrectionGuard as Guard;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use JsonException;

/** Token contains identities and hashes only; private current cash/account aggregates stay server-side. */
final class CorrectionPreviewToken
{
    private const array KEYS = ['schema', 'purpose', 'actor', 'site', 'receipt', 'shift', 'source_version', 'input', 'source', 'context', 'plan', 'issued', 'expires'];

    public function __construct(private Clock $clock, private CanonicalPayload $payloads, private StringEncrypter $encrypter) {}

    /**
     * @param  array<string,mixed>  $input
     * @param  array<string,mixed>  $context
     * @param  array<string,mixed>  $plan
     * @return array{preview_token:string,expires_at:string}
     */
    public function issue(string $purpose, string $actorId, string $shiftId, array $input, EffectiveReceiptSnapshot $source, array $context, array $plan): array
    {
        $this->scope($purpose, $actorId, $shiftId, $source);
        $now = $this->clock->now();
        $expires = $now->modify('+300 seconds');
        $claims = ['schema' => 1, 'purpose' => $purpose, 'actor' => $actorId, 'site' => $source->body['site_id'],
            'receipt' => $source->body['receipt_id'], 'shift' => $shiftId, 'source_version' => $source->body['source_version'],
            'input' => $this->payloads->hash($input), 'source' => $source->fingerprint, 'context' => $this->payloads->hash($context),
            'plan' => $this->payloads->hash($plan), 'issued' => $now->getTimestamp(), 'expires' => $expires->getTimestamp()];

        return ['preview_token' => $this->encrypter->encryptString(json_encode($claims, JSON_THROW_ON_ERROR)),
            'expires_at' => $expires->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** Call after writer locks and before recalculating an amount from potentially changed accounts. */
    /**
     * @param  array<string,mixed>  $input
     * @param  array<string,mixed>  $context
     */
    public function confirmContext(string $token, string $purpose, string $actorId, string $shiftId, array $input, EffectiveReceiptSnapshot $source, array $context): void
    {
        $claims = $this->claims($token, $purpose, $actorId, $shiftId, $input, $source);
        if (! hash_equals($claims['source'], $source->fingerprint) || ! hash_equals($claims['context'], $this->payloads->hash($context))
            || $claims['source_version'] !== $source->body['source_version']) {
            throw $this->stale();
        }
    }

    /**
     * @param  array<string,mixed>  $input
     * @param  array<string,mixed>  $context
     * @param  array<string,mixed>  $plan
     */
    public function confirm(string $token, string $purpose, string $actorId, string $shiftId, array $input, EffectiveReceiptSnapshot $source, array $context, array $plan): string
    {
        $this->confirmContext($token, $purpose, $actorId, $shiftId, $input, $source, $context);
        $claims = $this->claims($token, $purpose, $actorId, $shiftId, $input, $source);
        if (! hash_equals($claims['plan'], $this->payloads->hash($plan))) {
            throw $this->stale();
        }

        return $this->payloads->hash(['purpose' => $purpose, 'actor' => $actorId, 'input' => $claims['input'],
            'source' => $claims['source'], 'context' => $claims['context'], 'plan' => $claims['plan']]);
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    private function claims(string $token, string $purpose, string $actorId, string $shiftId, array $input, EffectiveReceiptSnapshot $source): array
    {
        $this->scope($purpose, $actorId, $shiftId, $source);
        try {
            $claims = json_decode($this->encrypter->decryptString($token), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->invalid();
        }
        if (! is_array($claims) || count($claims) !== count(self::KEYS) || array_diff(array_keys($claims), self::KEYS) !== []
            || ($claims['schema'] ?? null) !== 1 || ($claims['purpose'] ?? null) !== $purpose || ($claims['actor'] ?? null) !== $actorId
            || ($claims['site'] ?? null) !== $source->body['site_id'] || ($claims['receipt'] ?? null) !== $source->body['receipt_id']
            || ($claims['shift'] ?? null) !== $shiftId || ! is_int($claims['source_version'] ?? null) || $claims['source_version'] < 1
            || $claims['source_version'] > 4294967295 || ! is_int($claims['issued'] ?? null) || ! is_int($claims['expires'] ?? null)
            || $claims['expires'] - $claims['issued'] !== 300 || $claims['issued'] > $this->clock->now()->getTimestamp()) {
            throw $this->invalid();
        }
        foreach (['input', 'source', 'context', 'plan'] as $field) {
            if (! is_string($claims[$field] ?? null) || preg_match('/\A[a-f0-9]{64}\z/D', $claims[$field]) !== 1) {
                throw $this->invalid();
            }
        }
        if (! hash_equals($claims['input'], $this->payloads->hash($input))) {
            throw $this->invalid();
        }
        if ($claims['expires'] <= $this->clock->now()->getTimestamp()) {
            throw new DomainError('CORRECTION_PREVIEW_EXPIRED', 'Bản tính sửa phiếu đã hết hạn. Giữ nội dung và xem trước lại.', 409);
        }

        return $claims;
    }

    private function scope(string $purpose, string $actorId, string $shiftId, EffectiveReceiptSnapshot $source): void
    {
        Guard::check(in_array($purpose, ['REQUEST', 'APPROVAL'], true) && Guard::uuid($actorId) && Guard::uuid($shiftId)
            && Guard::uuid($source->body['site_id'] ?? null) && Guard::uuid($source->body['receipt_id'] ?? null), 'CORRECTION_TOKEN_SCOPE');
    }

    private function invalid(): DomainError
    {
        return new DomainError('CORRECTION_PREVIEW_INVALID', 'Bản tính không khớp người, điểm, ca hoặc nội dung sửa phiếu.', 409);
    }

    private function stale(): DomainError
    {
        return new DomainError('CORRECTION_PREVIEW_STALE', 'Nguồn, tài khoản hoặc phiên quỹ đã thay đổi. Giữ nội dung và xem trước lại.', 409);
    }
}
