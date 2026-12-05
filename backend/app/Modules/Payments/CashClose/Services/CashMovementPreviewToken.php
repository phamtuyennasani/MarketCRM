<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use JsonException;

/** Token carries identities and hashes only. Current cash facts never become public token fields. */
final class CashMovementPreviewToken
{
    public function __construct(private Clock $clock, private CanonicalPayload $canonical, private StringEncrypter $encrypter) {}

    /** @param array<string,mixed> $input
     * @param  array<string,mixed>  $context
     * @param  array<string,mixed>  $plan
     * @return array{preview_token:string,expires_at:string}
     */
    public function issue(string $purpose, string $actor, string $site, string $document, string $shift, array $input,
        string $source, array $context, array $plan): array
    {
        $now = $this->clock->now();
        $expires = $now->modify('+300 seconds');
        $claims = [...$this->facts($purpose, $actor, $site, $document, $shift, $input, $source, $context, $plan),
            'issued' => $now->getTimestamp(), 'expires' => $expires->getTimestamp()];

        return ['preview_token' => $this->encrypter->encryptString(json_encode($claims, JSON_THROW_ON_ERROR)),
            'expires_at' => $expires->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** @param array<string,mixed> $input
     * @param  array<string,mixed>  $context
     * @param  array<string,mixed>  $plan
     */
    public function confirm(mixed $token, string $purpose, string $actor, string $site, string $document, string $shift,
        array $input, string $source, array $context, array $plan): string
    {
        if (! is_string($token) || $token === '') {
            throw new DomainError('CASH_MOVEMENT_PREVIEW_REQUIRED', 'Xem trước và xác nhận lần giao tiền trước khi ghi.', 422);
        }
        try {
            $claims = json_decode($this->encrypter->decryptString($token), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->invalid();
        }
        $expected = $this->facts($purpose, $actor, $site, $document, $shift, $input, $source, $context, $plan);
        if (! is_array($claims) || count($claims) !== count($expected) + 2
            || ! is_int($claims['issued'] ?? null) || ! is_int($claims['expires'] ?? null)
            || $claims['expires'] - $claims['issued'] !== 300 || $claims['issued'] > $this->clock->now()->getTimestamp()) {
            throw $this->invalid();
        }
        if ($claims['expires'] <= $this->clock->now()->getTimestamp()) {
            throw new DomainError('CASH_MOVEMENT_PREVIEW_EXPIRED', 'Bản xem trước đã hết hạn. Giữ nội dung và xem lại.', 409);
        }
        unset($claims['issued'], $claims['expires']);
        if (! hash_equals($this->canonical->hash($expected), $this->canonical->hash($claims))) {
            throw new DomainError('CASH_MOVEMENT_PREVIEW_STALE', 'Nguồn, quỹ hoặc tiền đang dành đã thay đổi. Giữ nội dung và xem lại.', 409);
        }

        return $this->canonical->hash($expected);
    }

    /** @param array<string,mixed> $input
     * @param  array<string,mixed>  $context
     * @param  array<string,mixed>  $plan
     * @return array<string,mixed>
     */
    private function facts(string $purpose, string $actor, string $site, string $document, string $shift, array $input,
        string $source, array $context, array $plan): array
    {
        if (! in_array($purpose, ['MOVEMENT_CREATE', 'MOVEMENT_CONFIRM'], true)) {
            throw $this->invalid();
        }

        return ['schema' => 1, 'purpose' => $purpose, 'actor' => $actor, 'site' => $site, 'document' => $document,
            'shift' => $shift, 'input' => $this->canonical->hash($input), 'source' => $source,
            'context' => $this->canonical->hash($context), 'plan' => $this->canonical->hash($plan)];
    }

    private function invalid(): DomainError
    {
        return new DomainError('CASH_MOVEMENT_PREVIEW_INVALID', 'Bản xem trước không đúng người, điểm, ca hoặc nội dung.', 409);
    }
}
