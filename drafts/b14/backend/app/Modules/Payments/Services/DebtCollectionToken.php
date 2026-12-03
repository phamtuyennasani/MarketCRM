<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Models\User;
use App\Modules\Payments\Data\DebtCollectionData;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;
use LogicException;

final class DebtCollectionToken
{
    public function __construct(private Clock $clock, private CanonicalPayload $payloads) {}

    /** @return array{preview_token:string,expires_at:string} */
    public function issue(User $actor, DebtCollectionData $data, PaymentContext $context, SettlementPlan $plan): array
    {
        if ($plan->operation !== 'DEBT_COLLECTION' || $plan->retainedAmount === '0') {
            throw new LogicException('A zero collection preview must not issue a posting token.');
        }
        $now = $this->clock->now();
        $expires = $now->modify('+300 seconds');
        $claims = ['schema' => 1, 'purpose' => 'DEBT_COLLECTION', 'actor' => $actor->id, 'site' => $data->siteId,
            'shift' => $data->shiftId, 'input' => $this->payloads->hash($data->payload()),
            'context' => $this->payloads->hash($context->identityFacts()), 'plan' => $this->payloads->hash($context->fingerprintFacts($plan)),
            'issued' => $now->getTimestamp(), 'expires' => $expires->getTimestamp()];

        return ['preview_token' => Crypt::encryptString(json_encode($claims, JSON_THROW_ON_ERROR)),
            'expires_at' => $expires->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** Validate under the new-command locks before calculating from a changed debt/cash context. */
    public function confirmContext(User $actor, DebtCollectionData $data, PaymentContext $context): void
    {
        $claims = $this->claims($actor, $data);
        if (! hash_equals($claims['context'], $this->payloads->hash($context->identityFacts()))) {
            throw $this->stale();
        }
    }

    public function confirm(User $actor, DebtCollectionData $data, PaymentContext $context, SettlementPlan $plan): string
    {
        $claims = $this->claims($actor, $data);
        if (! hash_equals($claims['context'], $this->payloads->hash($context->identityFacts()))
            || ! hash_equals($claims['plan'], $this->payloads->hash($context->fingerprintFacts($plan)))) {
            throw $this->stale();
        }

        return $this->payloads->hash(['input' => $claims['input'], 'context' => $claims['context'], 'plan' => $claims['plan']]);
    }

    /** @return array{schema:int,purpose:string,actor:string,site:string,shift:string,input:string,context:string,plan:string,issued:int,expires:int} */
    private function claims(User $actor, DebtCollectionData $data): array
    {
        try {
            $claims = json_decode(Crypt::decryptString($data->previewToken ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->invalid();
        }
        if (! is_array($claims) || count($claims) !== 10 || array_diff(array_keys($claims), ['schema', 'purpose', 'actor', 'site', 'shift', 'input', 'context', 'plan', 'issued', 'expires']) !== []
            || ($claims['schema'] ?? null) !== 1 || ($claims['purpose'] ?? null) !== 'DEBT_COLLECTION'
            || ($claims['actor'] ?? null) !== $actor->id || ($claims['site'] ?? null) !== $data->siteId || ($claims['shift'] ?? null) !== $data->shiftId
            || ! is_string($claims['input'] ?? null) || ! is_string($claims['context'] ?? null) || ! is_string($claims['plan'] ?? null)
            || ! is_int($claims['issued'] ?? null) || ! is_int($claims['expires'] ?? null)
            || $claims['expires'] - $claims['issued'] !== 300 || $claims['issued'] > $this->clock->now()->getTimestamp()
            || preg_match('/^[a-f0-9]{64}$/D', $claims['input']) !== 1 || preg_match('/^[a-f0-9]{64}$/D', $claims['context']) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $claims['plan']) !== 1 || ! hash_equals($claims['input'], $this->payloads->hash($data->payload()))) {
            throw $this->invalid();
        }
        if ($claims['expires'] <= $this->clock->now()->getTimestamp()) {
            throw new DomainError('DEBT_COLLECTION_PREVIEW_EXPIRED', 'Bản tính thu nợ đã hết hạn. Giữ nội dung và xem lại trước khi xác nhận.', 409);
        }

        return $claims;
    }

    private function invalid(): DomainError
    {
        return new DomainError('DEBT_COLLECTION_PREVIEW_INVALID', 'Bản tính không khớp người, điểm, ca hoặc nội dung thu nợ.', 409);
    }

    private function stale(): DomainError
    {
        return new DomainError('SETTLEMENT_PREVIEW_STALE', 'Tài khoản, ca hoặc phiên quỹ đã thay đổi. Giữ nội dung và xác nhận lại bản tính mới.', 409);
    }
}
