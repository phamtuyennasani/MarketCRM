<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use JsonException;

/** Encrypted identities and hashes. Account and cash facts stay on the server. */
final class RefundPreviewToken
{
    private const array KEYS = ['schema', 'purpose', 'actor', 'site', 'document', 'shift', 'input', 'source', 'context', 'plan', 'issued', 'expires'];

    public function __construct(private Clock $clock, private CanonicalPayload $payloads, private StringEncrypter $encrypter) {}

    /** @param array<string,mixed> $input
     * @param  array<string,mixed>  $context
     * @param  array<string,mixed>  $plan
     * @return array{preview_token:string,expires_at:string}
     */
    public function issue(string $purpose, string $actorId, string $siteId, string $documentId, string $shiftId,
        array $input, string $source, array $context, array $plan): array
    {
        $this->scope($purpose, $actorId, $siteId, $documentId, $shiftId, $source);
        $now = $this->clock->now();
        $expires = $now->modify('+300 seconds');
        $claims = ['schema' => 1, 'purpose' => $purpose, 'actor' => $actorId, 'site' => $siteId, 'document' => $documentId,
            'shift' => $shiftId, 'input' => $this->payloads->hash($input), 'source' => $source,
            'context' => $this->payloads->hash($context), 'plan' => $this->payloads->hash($plan),
            'issued' => $now->getTimestamp(), 'expires' => $expires->getTimestamp()];

        return ['preview_token' => $this->encrypter->encryptString(json_encode($claims, JSON_THROW_ON_ERROR)),
            'expires_at' => $expires->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** Verify after current locks, before calculating against possibly changed balances.
     * @param  array<string,mixed>  $input
     * @param  array<string,mixed>  $context
     */
    public function confirmContext(string $token, string $purpose, string $actorId, string $siteId, string $documentId,
        string $shiftId, array $input, string $source, array $context): void
    {
        $claims = $this->claims($token, $purpose, $actorId, $siteId, $documentId, $shiftId, $input);
        if (! hash_equals($claims['source'], $source) || ! hash_equals($claims['context'], $this->payloads->hash($context))) {
            throw $this->stale();
        }
    }

    /** @param array<string,mixed> $input
     * @param  array<string,mixed>  $context
     * @param  array<string,mixed>  $plan
     */
    public function confirm(string $token, string $purpose, string $actorId, string $siteId, string $documentId,
        string $shiftId, array $input, string $source, array $context, array $plan): string
    {
        $this->confirmContext($token, $purpose, $actorId, $siteId, $documentId, $shiftId, $input, $source, $context);
        $claims = $this->claims($token, $purpose, $actorId, $siteId, $documentId, $shiftId, $input);
        if (! hash_equals($claims['plan'], $this->payloads->hash($plan))) {
            throw $this->stale();
        }

        return $this->payloads->hash(['purpose' => $purpose, 'actor' => $actorId, 'site' => $siteId, 'document' => $documentId,
            'shift' => $shiftId, 'input' => $claims['input'], 'source' => $source, 'context' => $claims['context'], 'plan' => $claims['plan']]);
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function claims(string $token, string $purpose, string $actorId, string $siteId, string $documentId,
        string $shiftId, array $input): array
    {
        try {
            $claims = json_decode($this->encrypter->decryptString($token), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->invalid();
        }
        if (! is_array($claims) || count($claims) !== count(self::KEYS) || array_diff(array_keys($claims), self::KEYS) !== []
            || ($claims['schema'] ?? null) !== 1 || ($claims['purpose'] ?? null) !== $purpose || ($claims['actor'] ?? null) !== $actorId
            || ($claims['site'] ?? null) !== $siteId || ($claims['document'] ?? null) !== $documentId || ($claims['shift'] ?? null) !== $shiftId
            || ! is_int($claims['issued'] ?? null) || ! is_int($claims['expires'] ?? null)
            || $claims['expires'] - $claims['issued'] !== 300 || $claims['issued'] > $this->clock->now()->getTimestamp()) {
            throw $this->invalid();
        }
        foreach (['input', 'source', 'context', 'plan'] as $field) {
            if (! is_string($claims[$field] ?? null) || preg_match('/\A[a-f0-9]{64}\z/D', $claims[$field]) !== 1) {
                throw $this->invalid();
            }
        }
        $this->scope($purpose, $actorId, $siteId, $documentId, $shiftId, $claims['source']);
        if (! hash_equals($claims['input'], $this->payloads->hash($input))) {
            throw $this->invalid();
        }
        if ($claims['expires'] <= $this->clock->now()->getTimestamp()) {
            throw new DomainError('REFUND_PREVIEW_EXPIRED', 'Bản tính hoàn tiền đã hết hạn. Giữ nội dung và xem trước lại.', 409);
        }

        return $claims;
    }

    private function scope(string $purpose, string $actorId, string $siteId, string $documentId, string $shiftId, string $source): void
    {
        Guard::check(in_array($purpose, ['APPROVAL', 'INTENT'], true) && preg_match('/\A[a-f0-9]{64}\z/D', $source) === 1,
            'REFUND_PREVIEW_SCOPE');
        foreach ([$actorId, $siteId, $documentId, $shiftId] as $id) {
            Guard::check(preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $id) === 1, 'REFUND_PREVIEW_SCOPE');
        }
    }

    private function invalid(): DomainError
    {
        return new DomainError('REFUND_PREVIEW_INVALID', 'Bản tính không khớp người, điểm, ca hoặc nội dung hoàn tiền.', 409);
    }

    private function stale(): DomainError
    {
        return new DomainError('REFUND_PREVIEW_STALE', 'Nguồn, tài khoản hoặc phần tiền đang dành đã đổi. Giữ nội dung và xem trước lại.', 409);
    }
}
