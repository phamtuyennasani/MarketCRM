<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\ReceiptComponent;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Modules\Cash\Actions\PostCashEvent;
use App\Modules\Identity\Access;
use App\Modules\Payments\Notifications\PaymentReceiptNotifications;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Services\CalculateSettlement;
use App\Modules\Payments\Services\PaymentContext;
use App\Modules\Payments\Services\SettlementPlan;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Modules\Receivables\Actions\PostEntry;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Decimal\Money;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Internal staging/finalization only; the caller owns its one CommandRunner transaction. */
final class PostSettlement
{
    public function __construct(private PaymentRuntime $runtime, private Access $access, private CalculateSettlement $calculator,
        private PaymentSourceProof $proof, private PostCashEvent $cash, private PostEntry $entries, private Clock $clock,
        private PaymentReceiptNotifications $notifications) {}

    public function stageCheckout(User $actor, CommandContext $command, Sale $sale, PaymentContext $context,
        SettlementPlan $plan, string $fingerprint): SaleSettlementSnapshot
    {
        $this->transaction();
        $this->authorize($actor, $context->site->id, true);
        $request = $this->claimed($actor, $command, 'sales.post', $context->site->id);
        $locked = $this->lockedContext($actor, $context->site->id, $context->shift->id, $context->session->id,
            $context->customer?->id, $context->account?->id, $sale->sale_kind, true);
        $this->sameContext($context, $locked);
        $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
        $this->must($sale->status === 'POSTED' && $sale->seller_id === $actor->id && $sale->site_id === $locked->site->id
            && $sale->shift_id === $locked->shift->id && $sale->business_period_id === $locked->shift->business_period_id
            && $sale->sale_kind === $plan->saleKind && $sale->customer_id === $locked->customer?->id
            && $sale->preview_fingerprint === $fingerprint && preg_match('/^[a-f0-9]{64}$/D', $fingerprint) === 1, 'SETTLEMENT_STAGE_SALE_INVALID');
        $total = Money::of('0');
        foreach ($sale->groups()->get() as $group) {
            $total = $total->plus(Money::of($group->confirmed_amount));
        }
        $this->must($total->toString() === $sale->total_amount, 'SETTLEMENT_STAGE_TOTAL_INVALID');
        $derived = $this->calculator->checkout($sale->sale_kind, $locked->debtBefore, $sale->total_amount, $plan->amountTendered);
        $this->samePlan($plan, $derived);
        $locked->assertLimits($derived);
        $this->unusedClaim($request->id);
        $this->must(! SaleSettlementSnapshot::query()->where('sale_id', $sale->id)->exists()
            && ! PaymentReceipt::query()->where('sale_id', $sale->id)->exists(), 'SETTLEMENT_SALE_ALREADY_STAGED');
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $receipt = $derived->retainedAmount === '0' ? null : $this->receipt($actor, $request, $locked, $derived, 'CHECKOUT',
            $sale->sale_kind, $sale->id, null, $sale->notes);

        return SaleSettlementSnapshot::query()->create([
            ...$this->sourceFields($request, $locked, $derived), 'sale_id' => $sale->id, 'sale_kind' => $sale->sale_kind,
            'receipt_id' => $receipt?->id, 'receipt_kind' => 'CHECKOUT', 'total_at_checkout' => $sale->total_amount,
            'paid_at_checkout' => $derived->paidAtCheckout, 'debt_added_at_checkout' => $derived->debtAddedAtCheckout,
            'debt_collection_amount' => $derived->debtCollectionAmount, 'cash_session_version_before' => $locked->cashSessionVersionBefore,
            'cash_session_version_after' => $locked->cashSessionVersionBefore + ($derived->retainedAmount !== '0' ? 1 : 0),
            'preview_fingerprint' => $fingerprint, 'actor_id' => $actor->id, 'posted_at' => $now, 'credit_entry_id' => null,
        ]);
    }

    /** No sale result keys are overwritten: the caller merges this into its original sales.post result.
     * @return array<string,mixed>
     */
    public function finishCheckout(User $actor, SaleSettlementSnapshot $snapshot): array
    {
        $this->transaction();
        $this->writableConnection($snapshot);
        $observed = SaleSettlementSnapshot::query()->findOrFail($snapshot->id);
        $this->authorize($actor, $observed->site_id, true);
        $this->sourceClaim($actor, $observed->request_result_id, 'sales.post', $observed->site_id);
        $locked = $this->lockedContext($actor, $observed->site_id, $observed->shift_id, $observed->cash_session_id,
            $observed->customer_id, $observed->account_id, $observed->sale_kind, true);
        $snapshot = SaleSettlementSnapshot::query()->whereKey($observed->id)->lockForUpdate()->firstOrFail();
        $this->must($snapshot->getRawOriginal() === $observed->getRawOriginal(), 'SETTLEMENT_SOURCE_CHANGED');
        $facts = $this->proof->settlement($snapshot, 'POSTING', $actor);
        /** @var SettlementPlan $plan */
        $plan = $facts['plan'];
        /** @var PaymentReceipt|null $receipt */
        $receipt = $facts['receipt'];
        $locked->assertLimits($plan);
        $cash = $receipt === null ? null : $this->cash->postReceipt($actor, $receipt->id);
        $credit = null;
        $debt = null;
        if ($plan->debtAddedAtCheckout !== '0') {
            $credit = $this->entries->post($actor, 'SALE_SETTLEMENT_SNAPSHOT', $snapshot->id);
        } elseif ($plan->debtCollectionAmount !== '0') {
            $this->must($receipt !== null, 'SETTLEMENT_COLLECTION_RECEIPT_MISSING');
            $debt = $this->entries->post($actor, 'PAYMENT_RECEIPT', $receipt->id);
        }
        // Immediate reciprocal FKs need transient NULL back-references; one final save per source completes them.
        if ($receipt !== null) {
            $receipt->fill(['cash_event_id' => $cash->id, 'debt_entry_id' => $debt?->id, 'status' => 'POSTED'])->save();
        }
        $snapshot->fill(['credit_entry_id' => $credit?->id, 'status' => 'POSTED'])->save();
        if ($receipt !== null) {
            $this->proof->receipt($receipt, 'POSTED', $actor);
            $this->notifications->posted($receipt);
        }
        $final = $this->proof->settlement($snapshot, 'POSTED', $actor);

        return [
            ...$this->publicMoney($final['plan']), 'snapshot_id' => $snapshot->id, 'receipt_id' => $snapshot->receipt_id,
            'receipt_kind' => $receipt?->kind, 'cash_event_id' => $receipt?->cash_event_id, 'credit_entry_id' => $snapshot->credit_entry_id,
            'debt_entry_id' => $receipt?->debt_entry_id, 'account_id' => $snapshot->account_id,
            'account_version_before' => $snapshot->account_version_before, 'account_version_after' => $snapshot->account_version_after,
            'cash_session_id' => $snapshot->cash_session_id, 'cash_session_version_before' => $snapshot->cash_session_version_before,
            'cash_session_version_after' => $snapshot->cash_session_version_after,
        ];
    }

    public function stageCollection(User $actor, CommandContext $command, PaymentContext $context, SettlementPlan $plan,
        ?string $code = null, ?string $notes = null): PaymentReceipt
    {
        $this->transaction();
        $this->authorize($actor, $context->site->id, false);
        $request = $this->claimed($actor, $command, 'payments.debt-collections.post', $context->site->id);
        $locked = $this->lockedContext($actor, $context->site->id, $context->shift->id, $context->session->id,
            $context->customer?->id, $context->account?->id, 'WHOLESALE', false);
        $this->sameContext($context, $locked);
        $derived = $this->calculator->collection($locked->debtBefore, $plan->amountTendered);
        $this->samePlan($plan, $derived);
        if ($derived->retainedAmount === '0') {
            throw new DomainError('NOTHING_TO_COLLECT', 'Không có khoản nợ cần thu hoặc tiền khách đưa bằng 0; chưa ghi phiếu thu.', 409);
        }
        $locked->assertLimits($derived);
        $this->unusedClaim($request->id);

        return $this->receipt($actor, $request, $locked, $derived, 'DEBT_COLLECTION', 'NONE', null, $code, $notes);
    }

    /** @return array<string,mixed> */
    public function finishCollection(User $actor, PaymentReceipt $receipt): array
    {
        $this->transaction();
        $this->writableConnection($receipt);
        $observed = PaymentReceipt::query()->findOrFail($receipt->id);
        $this->authorize($actor, $observed->site_id, false);
        $this->sourceClaim($actor, $observed->request_result_id, 'payments.debt-collections.post', $observed->site_id);
        $this->must($observed->kind === 'DEBT_COLLECTION' && $observed->sale_id === null && $observed->sale_kind_context === 'NONE', 'COLLECTION_SOURCE_KIND_INVALID');
        $locked = $this->lockedContext($actor, $observed->site_id, $observed->shift_id, $observed->cash_session_id,
            $observed->customer_id, $observed->account_id, 'WHOLESALE', false);
        $receipt = PaymentReceipt::query()->whereKey($observed->id)->lockForUpdate()->firstOrFail();
        $this->must($receipt->getRawOriginal() === $observed->getRawOriginal(), 'COLLECTION_SOURCE_CHANGED');
        $facts = $this->proof->receipt($receipt, 'POSTING', $actor);
        /** @var SettlementPlan $plan */
        $plan = $facts['plan'];
        $this->must($plan->retainedAmount !== '0' && $plan->debtCollectionAmount !== '0', 'NOTHING_TO_COLLECT');
        $locked->assertLimits($plan);
        $cash = $this->cash->postReceipt($actor, $receipt->id);
        $debt = $this->entries->post($actor, 'PAYMENT_RECEIPT', $receipt->id);
        $receipt->fill(['cash_event_id' => $cash->id, 'debt_entry_id' => $debt->id, 'status' => 'POSTED'])->save();
        $final = $this->proof->receipt($receipt, 'POSTED', $actor);
        $this->notifications->posted($receipt);
        $session = CashSession::query()->findOrFail($receipt->cash_session_id);
        $this->must($session->version === $locked->cashSessionVersionBefore + 1, 'COLLECTION_CASH_VERSION_INVALID');

        return [
            ...$this->publicMoney($final['plan']), 'document_id' => $receipt->id, 'type' => 'PAYMENT_RECEIPT', 'status' => 'POSTED', 'version' => 1,
            'receipt_id' => $receipt->id, 'receipt_kind' => $receipt->kind, 'snapshot_id' => null, 'cash_event_id' => $receipt->cash_event_id,
            'credit_entry_id' => null, 'debt_entry_id' => $receipt->debt_entry_id, 'account_id' => $receipt->account_id,
            'account_version_before' => $receipt->account_version_before, 'account_version_after' => $receipt->account_version_after,
            'cash_session_id' => $receipt->cash_session_id, 'cash_session_version_before' => $locked->cashSessionVersionBefore,
            'cash_session_version_after' => $session->version, 'site_id' => $receipt->site_id, 'shift_id' => $receipt->shift_id,
            'business_period_id' => $receipt->business_period_id, 'code' => $receipt->code,
            'posted_at' => $receipt->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
        ];
    }

    private function receipt(User $actor, RequestResult $request, PaymentContext $context, SettlementPlan $plan, string $kind,
        string $saleKind, ?string $saleId, ?string $code, ?string $notes): PaymentReceipt
    {
        $this->must($plan->retainedAmount !== '0' && $plan->receiptKind() === $kind, 'ZERO_OR_WRONG_RECEIPT');
        $code ??= 'PT-'.strtoupper((string) Str::uuid());
        if (preg_match('/\A[\x20-\x7e]{1,64}\z/D', $code) !== 1 || trim($code) === '') {
            throw ValidationException::withMessages(['code' => 'Mã phiếu thu phải gồm 1–64 ký tự ASCII và không chỉ có khoảng trắng.']);
        }
        if ($notes !== null && mb_strlen($notes) > 1000) {
            throw ValidationException::withMessages(['notes' => 'Ghi chú không được vượt 1000 ký tự.']);
        }
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        try {
            $receipt = PaymentReceipt::query()->create([
                ...$this->sourceFields($request, $context, $plan), 'code' => $code, 'kind' => $kind, 'method' => 'CASH',
                'sale_kind_context' => $saleKind, 'sale_id' => $saleId, 'received_at' => $now, 'posted_by' => $actor->id, 'posted_at' => $now,
                'cash_event_id' => null, 'debt_entry_id' => null, 'cash_event_type' => 'CUSTOMER_RECEIPT', 'notes' => $notes,
            ]);
        } catch (QueryException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062 && str_contains($error->getMessage(), 'payment_receipts_code_unique')) {
                throw ValidationException::withMessages(['code' => 'Mã phiếu thu đã tồn tại.']);
            }
            throw $error;
        }
        foreach ($plan->components() as $component) {
            $this->must(Money::of($component['amount'])->isPositive(), 'ZERO_RECEIPT_COMPONENT');
            ReceiptComponent::query()->create(['receipt_id' => $receipt->id, 'receipt_kind' => $kind, 'sale_kind_context' => $saleKind,
                'kind' => $component['kind'], 'amount' => $component['amount']]);
        }

        return $receipt;
    }

    /** @return array<string,mixed> */
    private function sourceFields(RequestResult $request, PaymentContext $context, SettlementPlan $plan): array
    {
        $changed = $plan->debtAddedAtCheckout !== '0' || $plan->debtCollectionAmount !== '0';

        return ['site_id' => $context->site->id, 'shift_id' => $context->shift->id, 'business_period_id' => $context->shift->business_period_id,
            'cash_session_id' => $context->session->id, 'customer_id' => $context->customer?->id, 'account_id' => $context->account?->id,
            'amount_tendered' => $plan->amountTendered, 'change_amount' => $plan->changeAmount, 'retained_amount' => $plan->retainedAmount,
            'debt_before' => $plan->debtBefore, 'debt_after' => $plan->debtAfter, 'account_version_before' => $context->accountVersionBefore,
            'account_version_after' => $context->accountVersionBefore === null ? null : $context->accountVersionBefore + ($changed ? 1 : 0),
            'status' => 'POSTING', 'version' => 1, 'request_result_id' => $request->id];
    }

    private function lockedContext(User $actor, string $siteId, string $shiftId, string $sessionId, ?string $customerId,
        ?string $accountId, string $saleKind, bool $checkout): PaymentContext
    {
        $site = Site::query()->whereKey($siteId)->lockForUpdate()->firstOrFail();
        $this->must($site->is_active && $site->opening_status === 'READY_TO_OPERATE', 'PAYMENT_SITE_NOT_READY');
        $setting = $this->runtime->active($siteId);
        $shift = Shift::query()->whereKey($shiftId)->lockForUpdate()->firstOrFail();
        $session = CashSession::query()->whereKey($sessionId)->lockForUpdate()->firstOrFail();
        $this->must($shift->site_id === $siteId && $shift->status === 'OPEN' && $shift->operating_mode === 'STOCK_AND_CASH'
            && $session->site_id === $siteId && $session->shift_id === $shiftId && $session->business_period_id === $shift->business_period_id
            && $session->expected_operating_mode === 'STOCK_AND_CASH' && $session->state === 'OPEN', 'PAYMENT_SCOPE_NOT_OPEN');
        $customer = $customerId === null ? null : Customer::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();
        $this->must(in_array($saleKind, ['RETAIL', 'WHOLESALE'], true)
            && ($customer === null || ($customer->type === $saleKind && (! $checkout || $customer->is_active))), 'PAYMENT_CUSTOMER_SCOPE_INVALID');
        $account = $accountId === null ? null : CustomerSiteAccount::query()->whereKey($accountId)->lockForUpdate()->firstOrFail();
        if ($saleKind === 'WHOLESALE') {
            $this->must($customer !== null && $account !== null && $account->customer_id === $customer->id && $account->site_id === $siteId
                && $account->initialization_status === 'READY', 'ACCOUNT_NOT_INITIALIZED');
        } else {
            $this->must($account === null, 'RETAIL_HAS_ACCOUNT');
        }
        $this->authorize($actor, $siteId, $checkout);

        $epoch = $setting->activation_epoch_id;
        $this->must($epoch !== null, 'PAYMENT_ACTIVATION_EPOCH_MISSING');

        return new PaymentContext($site, $shift, $session, $customer, $account, $epoch);
    }

    private function sameContext(PaymentContext $expected, PaymentContext $actual): void
    {
        $this->must($expected->identityFacts() === $actual->identityFacts() && $expected->cashBalanceBefore === $actual->cashBalanceBefore
            && $expected->cashSequenceBefore === $actual->cashSequenceBefore && $expected->accountSequenceBefore === $actual->accountSequenceBefore, 'PAYMENT_CONTEXT_CHANGED');
    }

    private function samePlan(SettlementPlan $expected, SettlementPlan $actual): void
    {
        $this->must($expected->toArray() === $actual->toArray(), 'PAYMENT_PLAN_CHANGED');
    }

    private function claimed(User $actor, CommandContext $context, string $operation, string $siteId): RequestResult
    {
        $this->must($context->actorUserId === $actor->id && $context->siteId === $siteId && $context->operation === $operation, 'PAYMENT_COMMAND_SCOPE');
        $request = RequestResult::query()->where('operation', $operation)->where('request_key', $context->requestKey)
            ->where('actor_user_id', $actor->id)->where('site_id', $siteId)->lockForUpdate()->first();
        $this->must($request !== null && $this->pending($request), 'PAYMENT_COMMAND_NOT_PENDING');

        return $request;
    }

    private function sourceClaim(User $actor, string $requestId, string $operation, string $siteId): RequestResult
    {
        $request = RequestResult::query()->whereKey($requestId)->lockForUpdate()->first();
        $this->must($request !== null && $request->operation === $operation && $request->actor_user_id === $actor->id
            && $request->site_id === $siteId && preg_match('/\A[\x21-\x7e]{1,128}\z/D', $request->request_key) === 1
            && $this->pending($request), 'PAYMENT_COMMAND_NOT_PENDING');

        return $request;
    }

    private function pending(RequestResult $request): bool
    {
        return $request->posted_at === null && $request->result_reference === null && $request->result_payload === null;
    }

    private function unusedClaim(string $requestId): void
    {
        $this->must(! PaymentReceipt::query()->where('request_result_id', $requestId)->exists()
            && ! SaleSettlementSnapshot::query()->where('request_result_id', $requestId)->exists(), 'PAYMENT_COMMAND_ALREADY_STAGED');
    }

    private function authorize(User $actor, string $siteId, bool $checkout): void
    {
        $this->access->authorize($actor, 'payments.view', $siteId);
        $this->access->authorize($actor, 'payments.receive', $siteId);
        if ($checkout) {
            $this->access->authorize($actor, 'sales.view', $siteId);
            $this->access->authorize($actor, 'sales.create', $siteId);
        }
    }

    /** @return array<string,mixed> */
    private function publicMoney(SettlementPlan $plan): array
    {
        $result = $plan->toArray();
        unset($result['operation']);
        $result['payment_status'] = $plan->paymentStatusAtCheckout;

        return $result;
    }

    private function writableConnection(PaymentReceipt|SaleSettlementSnapshot $source): void
    {
        $this->must($source->getConnection()->getName() === DB::connection()->getName(), 'PAYMENT_SOURCE_CONNECTION_INVALID');
    }

    private function transaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('PostSettlement joins the caller business transaction; it cannot commit or retry independently.');
        }
    }

    /** @phpstan-assert true $condition */
    private function must(bool $condition, string $code): void
    {
        if (! $condition) {
            throw new DomainError($code, 'Chứng từ thanh toán không còn khớp lệnh, phạm vi hoặc căn cứ đã xác nhận.', 409);
        }
    }
}
