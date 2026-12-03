<?php

namespace Tests\Feature\Payments\Opening;

use App\Models\BusinessPeriod;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\ReceivableCutoverBatch;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\SitePaymentSetting;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use Illuminate\Support\Str;
use Tests\Feature\Core\StockCounts\StockCountTestCase;

abstract class OpeningTestCase extends StockCountTestCase
{
    protected Customer $customer;

    protected ReceivableCutoverBatch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.enabled' => false]);
        $this->customer = Customer::factory()->create();
    }

    /** Creates actual core opening/shift/count/close; only B19 metadata is a test fixture. */
    protected function frozen(): void
    {
        $this->stock(['8', '30']);
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        $this->batch = ReceivableCutoverBatch::query()->create([
            'site_id' => $this->site->id, 'code' => 'CUTOVER-ONE', 'state' => 'LEGACY_FROZEN', 'version' => 1,
            'proposed_cutoff_at' => app(Clock::class)->now(), 'final_cutoff_at' => app(Clock::class)->now(),
            'legacy_shift_id' => $this->shift, 'legacy_business_period_id' => $snapshot->business_period_id,
            'legacy_close_snapshot_id' => $snapshot->id, 'legacy_basis_fingerprint' => $snapshot->snapshot_fingerprint,
            'source_note' => 'Fixture xác nhận đối chiếu sổ cũ tới mốc khóa', 'created_by' => $this->actor->id,
            'frozen_by' => $this->actor->id, 'frozen_at' => app(Clock::class)->now(),
        ]);
        SitePaymentSetting::query()->create(['site_id' => $this->site->id, 'enabled' => false, 'cutover_batch_id' => $this->batch->id, 'version' => 1]);
    }

    protected function active(): void
    {
        $this->frozen();
        $this->activateFixture();
    }

    protected function activateFixture(): void
    {
        $epoch = (string) Str::uuid();
        $created = app(CreateBusinessPeriod::class)->handle($this->actor, 'financial-next-period-create', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'financial-next-period-activate', ['business_period_id' => $created['document_id'], 'version' => 1]);
        $period = BusinessPeriod::query()->findOrFail($created['document_id']);
        $this->batch->getConnection()->transaction(function () use ($epoch, $period): void {
            $this->batch->fill(['state' => 'ACTIVE', 'version' => $this->batch->version + 1, 'activation_epoch_id' => $epoch,
                'activated_by' => $this->actor->id, 'activated_at' => app(Clock::class)->now(), 'effective_business_period_id' => $period->id])->save();
            SitePaymentSetting::query()->where('site_id', $this->site->id)->firstOrFail()->fill(['enabled' => true,
                'activation_epoch_id' => $epoch, 'activated_by' => $this->actor->id, 'activated_at' => app(Clock::class)->now(), 'version' => 2])->save();
        });
        config(['payments.enabled' => true]);
    }

    /** @return array<string,mixed> */
    protected function openingInput(string $amount = '1000000', ?Customer $customer = null): array
    {
        $customer ??= $this->customer;
        $account = CustomerSiteAccount::query()->where('customer_id', $customer->id)->where('site_id', $this->site->id)->first();

        return ['customer_id' => $customer->id, 'site_id' => $this->site->id, 'version' => $account->version ?? 0,
            'cutover_batch_id' => $this->batch->id, 'batch_version' => $this->batch->version,
            'cutoff_at' => $this->batch->final_cutoff_at->format('Y-m-d\TH:i:s.u\Z'),
            'legacy_basis_fingerprint' => $this->batch->legacy_basis_fingerprint, 'opening_amount' => $amount,
            'code' => 'OPENING-ONE', 'source_note' => 'Đã đối chiếu sổ ngoài CRM, gồm mọi khoản thu/bán tới mốc cuối.'];
    }

    /** @return array<string,mixed> */
    protected function opening(string $amount = '1000000', string $key = 'opening-one'): array
    {
        return app(PostOpeningReceivable::class)->handle($this->actor, $key, $this->openingInput($amount));
    }

    protected function nativeCustomer(string $code = 'CUSTOMER-NATIVE', ?string $siteId = null, bool $global = false): Customer
    {
        $result = app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Customers,
            ['code' => $code, 'name' => 'Khách kiểm thử', 'phone' => null, 'address' => null, 'notes' => null, 'type' => 'WHOLESALE', 'is_active' => true],
            'customer-create-'.$code, siteId: $global ? null : ($siteId ?? $this->site->id));

        return Customer::query()->findOrFail($result['document_id']);
    }

    protected function cashShift(): Shift
    {
        return Shift::factory()->create(['site_id' => $this->site->id, 'business_period_id' => $this->batch->effective_business_period_id,
            'operating_mode' => 'STOCK_AND_CASH', 'status' => 'OPEN', 'responsible_user_id' => $this->actor->id, 'opened_by' => $this->actor->id]);
    }

    /** @param array<string,mixed> $expected @param array<string,mixed> $actual */
    protected function assertCommandResultSame(array $expected, array $actual): void
    {
        // MySQL JSON object key order is not API semantics; scalar types remain exact.
        $this->assertSame(app(CanonicalPayload::class)->normalize($expected), app(CanonicalPayload::class)->normalize($actual));
    }
}
