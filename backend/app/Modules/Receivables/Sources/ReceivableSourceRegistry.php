<?php

namespace App\Modules\Receivables\Sources;

use App\Models\OpeningReceivable;
use App\Models\PaymentReceipt;
use App\Models\ReceivableAdjustment;
use App\Models\ReturnFinancialResolution;
use App\Models\SaleSettlementSnapshot;
use App\Models\SettlementCorrectionAccountEffect;
use App\Models\User;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Support\Errors\DomainError;
use Illuminate\Database\Eloquent\Model;

/** Only implemented, concrete sources may reach the internal ledger. */
final class ReceivableSourceRegistry
{
    public function __construct(private PaymentSourceProof $payments) {}

    /** The effect ID selects one immutable, server-derived B15 leg; no arbitrary delta/account input. */
    public function correctionEffect(string $effectId, bool $lock = false, ?string $connection = null): SettlementCorrectionAccountEffect
    {
        return SettlementCorrectionAccountEffect::on($connection)->whereKey($effectId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    public function returnResolution(string $id, bool $lock = false, ?string $connection = null): ReturnFinancialResolution
    {
        return ReturnFinancialResolution::on($connection)->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    public function source(string $type, string $id, bool $lock = false, ?string $connection = null): OpeningReceivable|ReceivableAdjustment|PaymentReceipt|SaleSettlementSnapshot
    {
        /** @var class-string<OpeningReceivable>|class-string<ReceivableAdjustment>|class-string<PaymentReceipt>|class-string<SaleSettlementSnapshot> $model */
        $model = match ($type) {
            'OPENING_RECEIVABLE' => OpeningReceivable::class,
            'RECEIVABLE_ADJUSTMENT' => ReceivableAdjustment::class,
            'PAYMENT_RECEIPT' => PaymentReceipt::class,
            'SALE_SETTLEMENT_SNAPSHOT' => SaleSettlementSnapshot::class,
            default => throw new DomainError('RECEIVABLE_SOURCE_UNSUPPORTED', 'Nguồn công nợ chưa được hỗ trợ.', 409),
        };
        $query = $model::on($connection)->whereKey($id);
        /** @var OpeningReceivable|ReceivableAdjustment|PaymentReceipt|SaleSettlementSnapshot $source */
        $source = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();

        return $source;
    }

    /** Semantic B14 descriptor; M08 leg() keeps its existing public return shape.
     * @return array<string,mixed>
     */
    public function descriptor(User $actor, PaymentReceipt|SaleSettlementSnapshot $source): array
    {
        return $source instanceof PaymentReceipt
            ? $this->payments->receipt($source, 'POSTING', $actor)
            : $this->payments->settlement($source, 'POSTING', $actor);
    }

    /** @return array{entry_type:string,source_leg:string,signed_amount:string,typed_column:string} */
    public function leg(Model $source): array
    {
        return match (true) {
            $source instanceof OpeningReceivable => ['entry_type' => 'OPENING', 'source_leg' => 'OPENING', 'signed_amount' => $source->opening_amount, 'typed_column' => 'opening_receivable_id'],
            $source instanceof ReceivableAdjustment => ['entry_type' => 'ADJUSTMENT', 'source_leg' => 'ADJUSTMENT', 'signed_amount' => $source->signed_amount, 'typed_column' => 'receivable_adjustment_id'],
            $source instanceof PaymentReceipt => ['entry_type' => 'DEBT_COLLECTION', 'source_leg' => 'DEBT_COLLECTION',
                'signed_amount' => '-'.$source->components()->where('kind', 'DEBT_COLLECTION')->sole()->amount, 'typed_column' => 'payment_receipt_id'],
            $source instanceof SaleSettlementSnapshot => ['entry_type' => 'SALE_CREDIT', 'source_leg' => 'SALE_CREDIT',
                'signed_amount' => $source->debt_added_at_checkout, 'typed_column' => 'sale_settlement_snapshot_id'],
            default => throw new DomainError('RECEIVABLE_SOURCE_UNSUPPORTED', 'Nguồn công nợ chưa được hỗ trợ.', 409),
        };
    }
}
