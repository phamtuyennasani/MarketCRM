<?php

declare(strict_types=1);

namespace Tests\Support\Backup;

use App\Models\BusinessPeriod;
use App\Models\CashCount;
use App\Models\CashFundMovement;
use App\Models\CashHandoverLine;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\Lot;
use App\Models\NotificationEvent;
use App\Models\PaymentReceipt;
use App\Models\Product;
use App\Models\ReceivableCutoverBatch;
use App\Models\RefundObligation;
use App\Models\RefundPayoutIntent;
use App\Models\ReportExport;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SettlementCorrection;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Inventory\StockCountCommands;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Actions\PreviewDebtCollection;
use App\Modules\Payments\CashClose\Actions\ApproveCashCount;
use App\Modules\Payments\CashClose\Actions\ConfirmCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovementConfirmation;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\ResolveCashHandover;
use App\Modules\Payments\CashClose\Actions\SaveCashCount;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\CashClose\Actions\SubmitCashCount;
use App\Modules\Payments\Corrections\Actions\ApproveSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\CreateSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\PreviewCorrectionApproval;
use App\Modules\Payments\Corrections\Actions\PreviewSettlementCorrection;
use App\Modules\Payments\Corrections\Services\EffectiveReceiptState;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\CreatePayoutIntent;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Modules\Reporting\Financial\Services\FinancialReportExportService;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Backup\BackupConfig;
use App\Support\Backup\BackupPaths;
use App\Support\Backup\FullFixtureManifest;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use DateTimeImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Unit\Shared\FrozenClock;

/** Persistent owned source; all business transitions use public application commands. */
final class FullFixtureBuilder
{
    private User $actor;

    private User $recipient;

    private Site $site;

    private Customer $customer;

    private Customer $correct;

    private Product $product;

    private CashSession $cash;

    private string $shift;

    /** @var list<array<string,mixed>> */
    private array $replays = [];

    /** @return array<string,mixed> */
    public function build(BackupConfig $config): array
    {
        config(['payments.enabled' => false]);
        $warehouse = (new FixtureBuilder)->buildOwnedWarehouse($config);
        $this->actor = User::query()->whereKey($warehouse['actors'][0]['id'])->firstOrFail();
        $this->recipient = User::factory()->create(['name' => 'Người nhận quỹ B19']);
        $this->recipient->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $this->time('2026-12-01T09:00:00.000001Z');
        $this->site = Site::factory()->create(['code' => 'B19_FINANCE', 'name' => 'Điểm phục hồi tài chính B19']);
        $this->actor->sites()->attach($this->site);
        $this->recipient->sites()->attach($this->site);
        $expires = app(Clock::class)->now()->modify('+30 days');
        $token = $this->recipient->createToken('B19 backup fixture', ['*'], $expires);
        $this->recipient->authDevices()->create(['token_id' => $token->accessToken->id, 'name' => 'B19 fixture', 'platform' => 'android', 'expires_at' => $expires]);
        $warehouse['actors'][] = ['id' => $this->recipient->id, 'role' => 'recipient', 'token_encrypted' => Crypt::encryptString($token->plainTextToken)];
        $this->product = Product::factory()->create(['code' => 'B19_PRODUCT']);
        $this->customer = Customer::factory()->create(['code' => 'B19_WRONG', 'name' => 'Khách bị thu nhầm B19']);
        $this->correct = Customer::factory()->create(['code' => 'B19_CORRECT', 'name' => 'Khách thực trả B19']);
        $zero = Customer::factory()->create(['code' => 'B19_ZERO']);
        $unknown = Customer::factory()->create(['code' => 'B19_UNKNOWN']);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'b19-stock-save', ['site_id' => $this->site->id, 'code' => 'B19-STOCK',
            'opening_at' => '2026-11-30T01:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '100',
            'lines' => [['lot_code' => 'B19-LOT', 'product_id' => $this->product->id, 'qty' => '100', 'condition' => 'SELLABLE', 'origin_received_at' => '2026-11-30T01:00:00Z']]]);
        app(PostOpeningBalance::class)->handle($this->actor, 'b19-stock-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $period = BusinessPeriod::query()->where('status', 'ACTIVE')->sole();
        $legacy = app(OpenShift::class)->handle($this->actor, 'b19-legacy-open', ['site_id' => $this->site->id, 'business_period_id' => $period->id]);
        $this->shift = $legacy['document_id'];
        $preparedInput = ['site_id' => $this->site->id, 'code' => 'B19-CUTOVER', 'source_note' => 'Đối chiếu sổ ngoài hệ thống, fixture public B19.', 'proposed_cutoff_at' => null];
        $prepared = app(PrepareCutover::class)->handle($this->actor, 'b19-cutover-prepare', $preparedInput);
        $this->remember('payments.cutover.prepare', 'b19-cutover-prepare', '/api/v1/receivable-cutovers', $preparedInput, $prepared);
        $this->closeStock('legacy');
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        $batch = ReceivableCutoverBatch::query()->whereKey($prepared['document_id'])->firstOrFail();
        app(FreezeLegacy::class)->handle($this->actor, 'b19-cutover-freeze', ['site_id' => $this->site->id, 'cutover_batch_id' => $batch->id,
            'expected_batch_version' => $batch->version, 'expected_setting_version' => SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version,
            'legacy_shift_id' => $this->shift, 'legacy_close_snapshot_id' => $snapshot->id, 'expected_basis_fingerprint' => $snapshot->snapshot_fingerprint]);
        $batch->refresh();
        foreach ([[$this->customer, '1000000', 'wrong'], [$this->correct, '100000', 'correct'], [$zero, '0', 'zero']] as [$customer, $amount, $tag]) {
            app(PostOpeningReceivable::class)->handle($this->actor, 'b19-debt-opening-'.$tag, ['customer_id' => $customer->id, 'site_id' => $this->site->id,
                'version' => 0, 'cutover_batch_id' => $batch->id, 'batch_version' => $batch->version,
                'cutoff_at' => $batch->final_cutoff_at->format('Y-m-d\TH:i:s.u\Z'), 'legacy_basis_fingerprint' => $batch->legacy_basis_fingerprint,
                'opening_amount' => $amount, 'code' => 'B19-OPEN-'.$tag, 'source_note' => 'Số thực đối chiếu có xác nhận, gồm mọi khoản tới mốc khóa.']);
        }
        $next = $this->period('2026-12-01', 'A');
        app(ActivateCutover::class)->handle($this->actor, 'b19-cutover-activate', ['site_id' => $this->site->id, 'cutover_batch_id' => $batch->id,
            'expected_batch_version' => $batch->version, 'expected_setting_version' => SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version,
            'effective_business_period_id' => $next, 'expected_basis_fingerprint' => $batch->legacy_basis_fingerprint]);
        config(['payments.enabled' => true]);
        $this->open($next, '0', [], 'A');
        $saleInput = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'sale_kind' => 'WHOLESALE', 'customer_id' => $this->customer->id,
            'amount_tendered' => '250000', 'groups' => [['product_id' => $this->product->id, 'total_qty' => '10', 'unit_price' => '40000']]];
        $saleInput['preview_token'] = app(PreviewSale::class)->handle($this->actor, $saleInput)['preview_token'];
        $sale = app(PostSale::class)->handle($this->actor, 'b19-checkout', $saleInput);
        $this->remember('sales.post', 'b19-checkout', '/api/v1/sales', $saleInput, $sale);
        $collectionInput = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'customer_id' => $this->customer->id, 'amount_tendered' => '300000'];
        $collectionInput['preview_token'] = app(PreviewDebtCollection::class)->handle($this->actor, $collectionInput)['preview_token'];
        $collection = app(CollectDebt::class)->handle($this->actor, 'b19-collection', $collectionInput);
        $this->remember('payments.debt-collections.post', 'b19-collection', '/api/v1/debt-collections', $collectionInput, $collection);
        $receipt = PaymentReceipt::query()->whereKey($collection['receipt_id'])->firstOrFail();
        $state = app(ReadSnapshot::class)->run(fn () => app(EffectiveReceiptState::class)->read($receipt->id));
        $correction = $this->correction(['schema' => 1, 'kind' => 'CUSTOMER', 'receipt_id' => $receipt->id, 'expected_source_version' => $state->body['source_version'],
            'expected_shift_id' => $this->shift, 'selected_segment_id' => $state->body['segments'][0]['id'], 'correct_customer_id' => $this->correct->id,
            'correction_amount' => '300000', 'reason' => 'Phiếu thu gốc ghi nhầm khách, đã xác minh người thực trả.', 'evidence_refs' => []], 'customer', true);
        $obligation = RefundObligation::query()->where('source_id', $correction->id)->sole();
        $intent = $this->intent($obligation, '100000', 'partial');
        $confirmation = ['schema' => 1, 'obligation_id' => $obligation->id, 'payout_intent_id' => $intent->id, 'expected_version' => 1,
            'amount' => '60000', 'method' => 'CASH', 'delivery_reference' => $intent->delivery_reference, 'confirmed_delivered' => true,
            'remainder_not_delivered' => true, 'remainder_reason' => 'Khách thực nhận 60000; phần còn lại hai bên xác nhận chưa giao.'];
        $paid = app(PostRefundPayout::class)->handle($this->actor, 'b19-payout-partial', $confirmation);
        $this->remember('payments.refund-payouts.post', 'b19-payout-partial', '/api/v1/refund-obligations/'.$obligation->id.'/payout-intents/'.$intent->id.'/confirm', $confirmation, $paid);
        $saleModel = Sale::query()->whereKey($sale['document_id'])->firstOrFail();
        $returnInput = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Khách trả 2.5 kg hàng đã mua.',
            'lines' => [['sale_item_id' => $saleModel->items()->sole()->id, 'qty' => '2.5', 'disposition' => 'SELLABLE']]];
        $returnInput['preview_token'] = app(PreviewSaleReturn::class)->handle($this->actor, $saleModel->id, $returnInput)['preview_token'];
        $return = app(ReceiveSaleReturn::class)->handle($this->actor, $saleModel->id, 'b19-return', $returnInput);
        $account = CustomerSiteAccount::query()->where('site_id', $this->site->id)->where('customer_id', $this->customer->id)->sole();
        $approval = ['schema' => 1, 'resolution_id' => $return['financial_resolution_id'], 'expected_version' => 1, 'expected_shift_id' => $this->shift,
            'expected_effective_source_version' => 1, 'expected_account_version' => $account->version,
            'confirmed_remaining_paid_amount' => '250000', 'confirmed_remaining_unpaid_amount' => '150000', 'confirmed_paid_amount' => '62500',
            'confirmed_unpaid_amount' => '37500', 'refund_amount' => '62500', 'debt_cancel_amount' => '37500',
            'reason' => 'Đã đối chiếu đơn nguồn và phần có trả tiền/chưa trả của hàng nhận lại.', 'evidence_note' => 'Đối chiếu khách và phiếu nguồn thực tế.'];
        $approval['preview_token'] = app(PreviewReturnResolution::class)->handle($this->actor, $approval)['preview_token'];
        app(ApproveReturnResolution::class)->handle($this->actor, 'b19-return-approve', $approval);
        $movement = $this->movement('100000', 'actual');
        $confirmMovement = ['schema' => 1, 'movement_id' => $movement->id, 'expected_version' => 1, 'expected_shift_id' => $this->shift,
            'actual_amount' => '80000', 'remainder_not_delivered' => true, 'reason' => 'Đã nhận 80000; phần dư xác nhận chưa giao.'];
        $confirmMovement['preview_token'] = app(PreviewCashFundMovementConfirmation::class)->handle($this->recipient, $confirmMovement)['preview_token'];
        app(ConfirmCashFundMovement::class)->handle($this->recipient, 'b19-remit-confirm', $confirmMovement);
        $this->expect($this->cash->fresh()->posted_balance === '410000');
        $closedCash = $this->cash;
        $count = $this->closeStock('cash-A', '410000');
        if ($count === null) {
            throw new RuntimeException('Cash close did not create its paired count.');
        }
        $handover = app(CreateCashHandover::class)->handle($this->actor, 'b19-handover-create', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'b19-handover-send', ['handover_id' => $handover['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => 'NEXT_SHIFT', 'recipient_id' => $this->actor->id, 'amount' => '300000'],
                ['destination_type' => 'MANAGER', 'recipient_id' => $this->recipient->id, 'amount' => '110000']]]);
        $nextLine = CashHandoverLine::query()->where('handover_id', $handover['document_id'])->where('destination_type', 'NEXT_SHIFT')->sole();
        $managerLine = CashHandoverLine::query()->where('handover_id', $handover['document_id'])->where('destination_type', 'MANAGER')->sole();
        $first = $this->receive($nextLine, '200000', 'first', true);
        $this->receive($managerLine, '100000', 'manager', false);
        app(ResolveCashHandover::class)->handle($this->actor, 'b19-manager-paper', ['handover_line_id' => $managerLine->id, 'expected_version' => $managerLine->fresh()->version,
            'amount' => '10000', 'responsible_user_id' => $this->actor->id, 'reason' => 'Xác minh trách nhiệm phần chưa nhận.', 'evidence_note' => 'Biên bản trách nhiệm; không phải tiền thực nhận hoặc nguồn quỹ.']);
        $this->time('2026-12-02T09:00:00.000001Z');
        $this->open($this->period('2026-12-02', 'B'), '200000', [$first['cash_source_id']], 'B');
        $late = $this->receive($nextLine->fresh(), '50000', 'late', true);
        app(FundCashSession::class)->handle($this->actor, 'b19-late-fund', ['site_id' => $this->site->id, 'shift_id' => $this->shift,
            'cash_session_id' => $this->cash->id, 'version' => $this->cash->fresh()->version, 'cash_source_id' => $late['cash_source_id']]);
        $checkoutReceipt = $receipt;
        $state = app(ReadSnapshot::class)->run(fn () => app(EffectiveReceiptState::class)->read($checkoutReceipt->id));
        $pending = $this->correction(['schema' => 1, 'kind' => 'AMOUNT', 'receipt_id' => $checkoutReceipt->id, 'expected_source_version' => $state->body['source_version'],
            'expected_shift_id' => $this->shift, 'selected_segment_id' => $state->body['segments'][0]['id'], 'amount_tendered' => '200000', 'actual_historical_change' => '0',
            'recipient_reference' => null, 'reason' => 'Đang chờ duyệt đối chiếu lại tiền của đơn nguồn.', 'evidence_refs' => []], 'pending', false);
        $this->intent($obligation->fresh(), '40000', 'pending');
        $pendingMovement = $this->movement('50000', 'pending');
        $this->expect($this->cash->fresh()->posted_balance === '250000' && $account->fresh()->balance === '1112500');
        $lot = Lot::query()->where('lot_code', 'B19-LOT')->sole();
        $warehouse['expected_inventory'][] = ['site_id' => $this->site->id, 'location_type' => 'SITE', 'lot_id' => $lot->id, 'condition' => 'SELLABLE', 'qty' => '92.500'];
        $warehouse['site_ids']['financial'] = $this->site->id;
        $warehouse['notifications']['event_ids'] = NotificationEvent::query()->pluck('id')->all();
        $warehouse['clock_now'] = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');
        $exports = [];
        foreach (['ORIGINAL', 'EFFECTIVE'] as $mode) {
            $filters = ['site_ids' => [$this->site->id], 'mode' => $mode, 'as_of' => $warehouse['clock_now']];
            $report = app(FinancialReportQuery::class)->read($this->actor, 'pay_collections', $filters);
            $export = app(FinancialReportExportService::class)->create($this->actor, 'pay_collections', 'b19-export-'.$mode,
                [...$filters, 'expected_source_fingerprint' => $report['source_fingerprint']]);
            $record = ReportExport::query()->whereKey($export['export_id'])->firstOrFail();
            app(FinancialReportExportService::class)->download($this->actor, $record->id);
            $exports[] = ['id' => $record->id, 'kind' => $record->kind, 'owner_actor_id' => $this->actor->id,
                'denied_actor_id' => $warehouse['actors'][2]['id'], 'sha256' => $record->sha256, 'size' => $record->size];
        }
        $this->expect(CustomerSiteAccount::query()->where('customer_id', $this->correct->id)->where('site_id', $this->site->id)->sole()->balance === '0');
        $this->expect($obligation->fresh()->paid_amount === '60000' && $obligation->fresh()->remaining_amount === '140000' && $obligation->fresh()->reserved_amount === '40000');
        $accounts = CustomerSiteAccount::query()->where('site_id', $this->site->id)->where('initialization_status', 'READY')->get()->map(fn ($row): array => ['id' => $row->id, 'balance' => $row->balance, 'version' => $row->version, 'sequence' => $row->last_sequence])->all();
        $obligations = RefundObligation::query()->get()->map(fn ($row): array => $row->only(['id', 'approved_amount', 'paid_amount', 'remaining_amount', 'reserved_amount', 'version']))->all();
        $cash = [];
        foreach ([[$closedCash->fresh(), '0', '410000'], [$this->cash->fresh(), '90000', '160000']] as [$session, $reserved, $available]) {
            $cash[] = ['id' => $session->id, 'state' => $session->state, 'balance' => $session->posted_balance, 'reserved_amount' => $reserved,
                'available_amount' => $available, 'version' => $session->version, 'sequence' => $session->last_sequence];
        }
        $candidate = ['format_version' => 1, 'kind' => 'B19_FULL_APPLICATION_FIXTURE', 'fixture_id' => (string) Str::uuid(),
            'warehouse' => FixtureManifest::validate($warehouse), 'financial' => ['receipt_ids' => [$sale['receipt_id'], $receipt->id],
                'correction_ids' => [$correction->id, $pending->id], 'resolution_ids' => [$return['financial_resolution_id']], 'cash_count_ids' => [$count->id],
                'handover_ids' => [$handover['document_id']], 'movement_ids' => [$movement->id, $pendingMovement->id], 'unknown_customer_ids' => [$unknown->id],
                'expected_accounts' => $accounts, 'expected_obligations' => $obligations, 'expected_cash' => $cash, 'replays' => $this->replays, 'exports' => $exports]];
        BackupPaths::writeJson($config->values['paths']['evidence_parent'].'/candidate-fixture.json', $candidate);
        $fixture = FullFixtureManifest::validate($candidate);
        (new FullFinancialProof($fixture))->read();

        return $fixture;
    }

    /** @return array<string,mixed> */
    private function receive(CashHandoverLine $line, string $amount, string $tag, bool $same): array
    {
        return app(ReceiveCashHandover::class)->handle($line->destination_type === 'MANAGER' ? $this->recipient : $this->actor, 'b19-handover-receive-'.$tag, ['handover_line_id' => $line->id,
            'expected_version' => $line->version, 'actual_amount' => $amount, 'same_keeper_recount' => $same,
            'evidence_note' => 'Người nhận tự kiểm đếm số thực nhận cho đúng lần giao.']);
    }

    /** @param list<string> $sourceIds */
    private function open(string $period, string $amount, array $sourceIds, string $tag): void
    {
        $input = ['site_id' => $this->site->id, 'business_period_id' => $period, 'opening' => ['opening_amount' => $amount, 'cash_source_ids' => $sourceIds]];
        $result = app(OpenShift::class)->handle($this->actor, 'b19-public-open-'.$tag, $input);
        $this->shift = $result['document_id'];
        $this->cash = CashSession::query()->where('shift_id', $this->shift)->sole();
        $this->remember('shifts.open', 'b19-public-open-'.$tag, '/api/v1/shifts/open', $input, $result);
    }

    private function period(string $start, string $tag): string
    {
        $created = app(CreateBusinessPeriod::class)->handle($this->actor, 'b19-period-'.$tag, ['start_date' => $start, 'end_date' => (new DateTimeImmutable($start))->modify('+1 day')->format('Y-m-d')]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'b19-period-activate-'.$tag, ['business_period_id' => $created['document_id'], 'version' => 1]);

        return $created['document_id'];
    }

    private function closeStock(string $tag, ?string $counted = null): ?CashCount
    {
        $commands = app(StockCountCommands::class);
        $shift = Shift::query()->whereKey($this->shift)->firstOrFail();
        $result = $commands->begin($this->actor, 'b19-count-begin-'.$tag, ['site_id' => $this->site->id, 'expected_shift_id' => $shift->id, 'version' => $shift->version]);
        $stock = StockCount::query()->whereKey($result['document_id'])->firstOrFail();
        $cash = null;
        if ($counted !== null) {
            $cash = CashCount::query()->whereKey($result['cash_count_id'])->firstOrFail();
            app(SaveCashCount::class)->handle($this->actor, 'b19-cash-save-'.$tag, ['cash_count_id' => $cash->id, 'expected_version' => $cash->version, 'counted_amount' => $counted, 'reason' => 'Đếm thực tế và đối chiếu quỹ.']);
            app(SubmitCashCount::class)->handle($this->actor, 'b19-cash-submit-'.$tag, ['cash_count_id' => $cash->id, 'expected_version' => $cash->fresh()->version]);
            app(ApproveCashCount::class)->handle($this->actor, 'b19-cash-approve-'.$tag, ['cash_count_id' => $cash->id, 'expected_version' => $cash->fresh()->version]);
        }
        $lines = $stock->lines()->orderBy('line_no')->get()->map(fn ($line): array => ['id' => $line->id, 'actual_qty' => $line->book_qty,
            'new_waste_qty' => '0.000', 'waste_reason_id' => null, 'adjustment_reason_id' => null, 'verification_note' => null, 'notes' => null])->all();
        $commands->change($this->actor, $stock->id, 'b19-stock-save-'.$tag, ['version' => $stock->version, 'lines' => $lines], 'save');
        $commands->change($this->actor, $stock->id, 'b19-stock-submit-'.$tag, ['version' => $stock->fresh()->version], 'submit');
        $commands->change($this->actor, $stock->id, 'b19-stock-approve-'.$tag, ['version' => $stock->fresh()->version], 'approve');
        $input = ['version' => $shift->fresh()->version, 'stock_count_id' => $stock->id, 'stock_count_version' => $stock->fresh()->version];
        if ($cash !== null) {
            $input += ['cash_count_id' => $cash->id, 'cash_count_version' => $cash->fresh()->version];
        }
        $commands->close($this->actor, $this->shift, 'b19-close-'.$tag, $input);

        return $cash?->fresh();
    }

    /** @param array<string,mixed> $input */
    private function correction(array $input, string $tag, bool $approve): SettlementCorrection
    {
        $input['preview_token'] = app(PreviewSettlementCorrection::class)->handle($this->actor, $input)['preview_token'];
        $result = app(CreateSettlementCorrection::class)->handle($this->actor, 'b19-correction-'.$tag, $input);
        $source = SettlementCorrection::query()->whereKey($result['correction_id'])->firstOrFail();
        if ($approve) {
            $approval = ['schema' => 1, 'correction_id' => $source->id, 'expected_version' => $source->version, 'expected_source_version' => $source->source_version, 'expected_shift_id' => $this->shift];
            $approval['preview_token'] = app(PreviewCorrectionApproval::class)->handle($this->actor, $approval)['preview_token'];
            app(ApproveSettlementCorrection::class)->handle($this->actor, 'b19-correction-approve-'.$tag, $approval);
        }

        return $source->fresh();
    }

    private function intent(RefundObligation $source, string $amount, string $tag): RefundPayoutIntent
    {
        $input = ['schema' => 1, 'obligation_id' => $source->id, 'expected_version' => $source->version, 'expected_shift_id' => $this->shift,
            'amount' => $amount, 'method' => 'CASH', 'delivery_reference' => 'B19-DELIVERY-'.$tag];
        $input['preview_token'] = app(PreviewRefundPayoutIntent::class)->handle($this->actor, $input)['preview_token'];
        $result = app(CreatePayoutIntent::class)->handle($this->actor, 'b19-intent-'.$tag, $input);

        return RefundPayoutIntent::query()->whereKey($result['document_id'])->firstOrFail();
    }

    private function movement(string $amount, string $tag): CashFundMovement
    {
        $input = ['schema' => 1, 'site_id' => $this->site->id, 'cash_session_id' => $this->cash->id, 'expected_shift_id' => $this->shift,
            'expected_cash_version' => $this->cash->fresh()->version, 'recipient_id' => $this->recipient->id, 'amount' => $amount, 'reason' => 'Khoản nộp giữa ca đã kiểm đếm, chờ người nhận xác nhận.'];
        $input['preview_token'] = app(PreviewCashFundMovement::class)->handle($this->actor, $input)['preview_token'];
        $result = app(CreateCashFundMovement::class)->handle($this->actor, 'b19-remit-'.$tag, $input);

        return CashFundMovement::query()->whereKey($result['document_id'])->firstOrFail();
    }

    /** @param array<string,mixed> $input
     * @param array<string,mixed> $result */
    private function remember(string $operation, string $key, string $path, array $input, array $result): void
    {
        if ($operation === 'payments.refund-payouts.post') {
            unset($input['obligation_id'], $input['payout_intent_id']);
        }
        $this->replays[] = ['actor_id' => $this->actor->id, 'operation' => $operation, 'request_key' => $key, 'site_id' => $this->site->id,
            'api_path' => $path, 'input_encrypted' => Crypt::encryptString(json_encode($input, JSON_THROW_ON_ERROR)), 'result_sha256' => app(CanonicalPayload::class)->hash($result)];
    }

    private function time(string $value): void
    {
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($value)));
    }

    private function expect(bool $condition): void
    {
        if (! $condition) {
            throw new RuntimeException('Full fixture differs from its independent literal oracle.');
        }
    }
}
