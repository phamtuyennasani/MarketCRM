<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\ReceivableCutoverBatch;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\Contracts\CheckoutContextProvider;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Sales\Data\SaleData;
use App\Support\Errors\DomainError;
use Illuminate\Validation\ValidationException;

final class PaymentContexts implements CheckoutContextProvider
{
    public function __construct(private Access $access, private PaymentRuntime $runtime) {}

    public function prepare(User $actor, SaleData $data, bool $lock = false, string $connection = 'mysql'): ?PaymentContext
    {
        $context = $this->context($actor, $data->siteId, $data->shiftId, $data->customerId, $data->saleKind, true, $lock, $connection);
        if ($context === null && $data->amountTendered !== null) {
            throw ValidationException::withMessages(['amount_tendered' => 'Ca kho chưa ghi nhận thu tiền.']);
        }
        if ($context !== null && $data->amountTendered === null) {
            throw ValidationException::withMessages(['amount_tendered' => 'Nhập tiền khách đưa, kể cả giá trị 0.']);
        }

        return $context;
    }

    public function collection(User $actor, string $siteId, string $shiftId, string $customerId, bool $lock = false, string $connection = 'mysql'): PaymentContext
    {
        $context = $this->context($actor, $siteId, $shiftId, $customerId, 'WHOLESALE', false, $lock, $connection);
        if ($context === null) {
            throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Thu nợ yêu cầu ca tiền đang mở.');
        }

        return $context;
    }

    /** History/replay checks current read rights, never current runtime or state. */
    public function result(User $actor, Sale $sale): void
    {
        $this->access->authorize($actor, 'sales.view', $sale->site_id);
        if ($sale->shift->operating_mode === 'STOCK_AND_CASH') {
            $this->access->authorize($actor, 'payments.view', $sale->site_id);
        }
    }

    /** Read-only when lock=false: never calls PaymentRuntime::active/FOR UPDATE. */
    private function context(User $actor, string $siteId, string $shiftId, ?string $customerId, string $saleKind,
        bool $checkout, bool $lock, string $connection): ?PaymentContext
    {
        $this->runtime->assertFull();
        $this->authorize($actor, $siteId, $checkout, false);
        $site = Site::on($connection)->whereKey($siteId)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
            throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm chưa sẵn sàng vận hành.');
        }
        // Settings precede Shift/Session/Customer/Account locks. This is also the
        // full-profile barrier for new commands on an old stock-only shift.
        $setting = SitePaymentSetting::on($connection)->where('site_id', $siteId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        $batch = $setting?->cutover_batch_id === null ? null : ReceivableCutoverBatch::on($connection)->whereKey($setting->cutover_batch_id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        $shift = Shift::on($connection)->whereKey($shiftId)->where('site_id', $siteId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if (! $shift || $shift->status !== 'OPEN') {
            throw new DomainError(match ($shift?->status) {
                'COUNTING' => 'SHIFT_COUNTING', 'CLOSED' => 'SHIFT_CLOSED', default => 'SHIFT_NOT_OPEN',
            }, 'Ca không còn mở. Giữ nội dung và kiểm tra lại ca.');
        }
        if ($batch?->state === 'LEGACY_FROZEN') {
            throw new DomainError('PAYMENTS_LEGACY_FROZEN', 'Điểm đang khóa chuyển sổ; chưa thể ghi giao dịch mới.');
        }
        if ($shift->operating_mode === 'STOCK_ONLY') {
            if ($batch?->state === 'ACTIVE') {
                throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Điểm đã chuyển sổ; không ghi tiếp vào ca kho cũ.');
            }

            return null;
        }
        if ($shift->operating_mode !== 'STOCK_AND_CASH') {
            throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Mode ca chưa được hỗ trợ.');
        }
        if (config('payments.enabled') !== true) {
            throw new DomainError('PAYMENTS_NOT_ENABLED', 'Nghiệp vụ tiền chưa được cho phép vận hành.');
        }
        if (! $setting || ! $setting->enabled || ! $batch || $batch->site_id !== $siteId || $batch->state !== 'ACTIVE'
            || $setting->activation_epoch_id === null || $setting->activation_epoch_id !== $batch->activation_epoch_id) {
            throw new DomainError('PAYMENTS_SITE_NOT_ACTIVE', 'Điểm chưa được kích hoạt tài chính.');
        }
        $this->authorize($actor, $siteId, $checkout, true);
        $session = CashSession::on($connection)->where('shift_id', $shift->id)->where('site_id', $siteId)
            ->where('business_period_id', $shift->business_period_id)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if (! $session || $session->state !== 'OPEN') {
            throw new DomainError(match ($session?->state) {
                'COUNTING' => 'CASH_SESSION_COUNTING', 'CLOSED' => 'CASH_SESSION_CLOSED', default => 'CASH_SESSION_NOT_OPEN',
            }, 'Phiên quỹ không còn mở. Giữ nội dung và kiểm tra lại ca.');
        }
        $customer = null;
        if ($customerId !== null) {
            $this->access->authorize($actor, 'customers.view', $siteId);
            $customer = Customer::on($connection)->whereKey($customerId)->when($lock, fn ($query) => $query->lockForUpdate())->first();
            if (! $customer || $customer->type !== $saleKind || ($checkout && ! $customer->is_active)) {
                throw ValidationException::withMessages(['customer_id' => $checkout
                    ? 'Chọn hồ sơ khách đang hoạt động đúng loại bán.' : 'Thu nợ cần đúng hồ sơ khách sỉ.']);
            }
        }
        $account = null;
        if ($saleKind === 'WHOLESALE') {
            if ($customer === null) {
                throw ValidationException::withMessages(['customer_id' => 'Bán sỉ hoặc thu nợ cần chọn khách sỉ.']);
            }
            $account = CustomerSiteAccount::on($connection)->where('customer_id', $customer->id)->where('site_id', $siteId)
                ->when($lock, fn ($query) => $query->lockForUpdate())->first();
            if (! $account || $account->initialization_status !== 'READY') {
                throw new DomainError('ACCOUNT_NOT_INITIALIZED', 'Tài khoản khách tại điểm chưa được xác nhận nợ đầu.');
            }
        }
        // Recheck current authorization after a potentially blocking site lock.
        $this->authorize($actor, $siteId, $checkout, true);

        return new PaymentContext($site, $shift, $session, $customer, $account, $setting->activation_epoch_id);
    }

    private function authorize(User $actor, string $siteId, bool $checkout, bool $money): void
    {
        if ($checkout) {
            $this->access->authorize($actor, 'sales.create', $siteId);
            $this->access->authorize($actor, 'sales.view', $siteId);
        }
        if ($money || ! $checkout) {
            $this->access->authorize($actor, 'payments.receive', $siteId);
            $this->access->authorize($actor, 'payments.view', $siteId);
        }
    }
}
