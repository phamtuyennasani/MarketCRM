<?php

declare(strict_types=1);

namespace App\Modules\Purchasing;

use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Purchasing\Data\PurchasePlanData;
use App\Modules\Purchasing\Notifications\PurchasingNotifications;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PurchasePlanCommands
{
    public function __construct(private CommandRunner $commands, private Access $access, private PurchasingAccess $reads, private AuditWriter $audit, private Clock $clock, private PurchasingNotifications $notifications) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function save(User $actor, string $key, array $input, ?string $id = null): array
    {
        Validator::make(['id' => $id], ['id' => ['nullable', 'uuid']])->validate();
        $data = PurchasePlanData::from($input, $id === null);
        $context = new CommandContext($actor->id, 'purchasing.purchase-plan.save', $key, $data->siteId);

        return $this->uniqueCode(fn () => $this->commands->run($context, ['id' => $id, 'data' => $data->payload()], function () use ($actor, $context, $data, $id): array {
            $this->lockSite($actor, $data->siteId);
            $plan = $id === null ? new PurchasePlan : PurchasePlan::query()->lockForUpdate()->findOrFail($id);
            if ($plan->exists) {
                $this->assertScopeVersion($plan, $data->siteId, $data->version);
                $this->requireStatus($plan, ['DRAFT']);
            }
            $this->activeCatalog($data->supplierId, $data->lines);
            $this->access->authorize($actor, 'suppliers.view', $data->siteId);
            $oldCosts = [];
            if ($plan->exists) {
                $oldCosts = $this->costs(array_values($plan->lines()->get()->toArray()));
                if ($oldCosts !== []) {
                    $this->access->authorize($actor, 'costs.view', $data->siteId);
                }
            }
            if ($oldCosts !== $this->costs($data->lines)) {
                $this->access->authorize($actor, 'costs.manage', $data->siteId);
            }
            $before = $plan->exists ? $this->result($plan) : [];
            $plan->fill(['site_id' => $data->siteId, 'supplier_id' => $data->supplierId, 'code' => $data->code, 'expected_date' => $data->expectedDate,
                'notes' => $data->notes, 'status' => 'DRAFT', 'version' => $plan->exists ? $plan->version + 1 : 1, 'created_by' => $plan->created_by ?? $actor->id])->save();
            // Draft lines have no receipt references. Replacing the set also safely handles row reordering.
            $plan->lines()->delete();
            foreach ($data->lines as $index => $line) {
                $plan->lines()->create([...$line, 'line_no' => $index + 1, 'received_qty' => '0.000']);
            }
            $result = $this->result($plan);
            $this->audit->record($context, 'purchasing.purchase-plan.saved', $before, $result, $plan->id);

            return $result;
        }, fn (array $result) => $this->authorizeResult($actor, $result)));
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function send(User $actor, string $id, string $key, array $input): array
    {
        return $this->transition($actor, $id, $key, 'send', $input, function (PurchasePlan $plan) use ($actor): void {
            $this->requireStatus($plan, ['DRAFT']);
            $lines = array_values($plan->lines()->get()->toArray());
            if ($lines === []) {
                throw new DomainError('PURCHASE_PLAN_EMPTY', 'Phiếu gửi phải có ít nhất một sản phẩm.');
            }
            $this->activeCatalog($plan->supplier_id, $lines);
            $plan->fill(['status' => 'SENT', 'sent_by' => $actor->id, 'sent_at' => $this->clock->now()]);
        });
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function cancel(User $actor, string $id, string $key, array $input): array
    {
        return $this->transition($actor, $id, $key, 'cancel', $input, function (PurchasePlan $plan, array $values) use ($actor): void {
            $this->requireStatus($plan, ['DRAFT', 'SENT']);
            if ($plan->receipts()->exists() || $plan->lines()->where('received_qty', '>', '0')->exists()) {
                throw new DomainError('PURCHASE_PLAN_ALREADY_RECEIVED', 'Phiếu đã thực nhận không thể hủy. Hãy đóng phần còn thiếu.');
            }
            $plan->fill(['status' => 'CANCELLED', 'cancelled_by' => $actor->id, 'cancelled_at' => $this->clock->now(), 'cancel_reason' => $values['reason']]);
        });
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function closeShort(User $actor, string $id, string $key, array $input): array
    {
        return $this->transition($actor, $id, $key, 'close-short', $input, function (PurchasePlan $plan, array $values) use ($actor): void {
            $this->requireStatus($plan, ['SENT', 'PARTIAL']);
            if (! $plan->lines()->whereColumn('received_qty', '<', 'planned_qty')->exists()) {
                throw new DomainError('PURCHASE_PLAN_NO_REMAINDER', 'Phiếu không còn lượng chờ giao để đóng thiếu.');
            }
            $plan->fill(['status' => 'CLOSED_SHORT', 'closed_by' => $actor->id, 'closed_at' => $this->clock->now(), 'close_reason' => $values['reason']]);
        });
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function copy(User $actor, string $id, string $key, array $input): array
    {
        $values = $this->transitionData($id, $input, 'copy');
        $context = new CommandContext($actor->id, 'purchasing.purchase-plan.copy', $key, $values['site_id']);

        return $this->uniqueCode(fn () => $this->commands->run($context, ['id' => $id, 'data' => $values], function () use ($actor, $id, $values, $context): array {
            $this->lockSite($actor, $values['site_id']);
            $source = PurchasePlan::query()->lockForUpdate()->findOrFail($id);
            $this->assertScopeVersion($source, $values['site_id'], $values['version']);
            $this->reads->plan($actor, $source);
            $this->access->authorize($actor, 'suppliers.view', $source->site_id);
            $lines = $source->lines()->orderBy('line_no')->get();
            $this->activeCatalog($source->supplier_id, array_values($lines->toArray()));
            if ($this->costs(array_values($lines->toArray())) !== []) {
                $this->access->authorize($actor, 'costs.view', $source->site_id);
                $this->access->authorize($actor, 'costs.manage', $source->site_id);
            }
            $copy = PurchasePlan::query()->create(['site_id' => $source->site_id, 'supplier_id' => $source->supplier_id, 'code' => $values['code'],
                'expected_date' => $values['expected_date'], 'notes' => $source->notes, 'status' => 'DRAFT', 'version' => 1, 'created_by' => $actor->id]);
            foreach ($lines as $line) {
                $copy->lines()->create([...$line->only(['product_id', 'line_no', 'planned_qty', 'optional_expected_cost', 'proposed_sale_price', 'notes']),
                    'expected_date' => $values['expected_date'], 'received_qty' => '0.000']);
            }
            $result = [...$this->result($copy), 'source_document_id' => $source->id];
            $this->audit->record($context, 'purchasing.purchase-plan.copied', after: $result, documentId: $copy->id);

            return $result;
        }, fn (array $result) => $this->authorizeResult($actor, $result)));
    }

    /** @param array<string, mixed> $input
     * @param  Closure(PurchasePlan, array<string, mixed>): void  $apply
     * @return array<string, mixed>
     */
    private function transition(User $actor, string $id, string $key, string $operation, array $input, Closure $apply): array
    {
        $values = $this->transitionData($id, $input, $operation);
        $context = new CommandContext($actor->id, 'purchasing.purchase-plan.'.$operation, $key, $values['site_id']);

        return $this->commands->run($context, ['id' => $id, 'data' => $values], function () use ($actor, $id, $values, $context, $operation, $apply): array {
            $this->lockSite($actor, $values['site_id']);
            $plan = PurchasePlan::query()->lockForUpdate()->findOrFail($id);
            $this->assertScopeVersion($plan, $values['site_id'], $values['version']);
            $before = $this->result($plan);
            $apply($plan, $values);
            $plan->version++;
            $plan->save();
            if ($operation === 'send') {
                $this->notifications->sent($plan);
            }
            $result = $this->result($plan);
            $this->audit->record($context, 'purchasing.purchase-plan.'.$operation, $before, $result, $plan->id);

            return $result;
        }, fn (array $result) => $this->authorizeResult($actor, $result));
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function transitionData(string $id, array $input, string $operation): array
    {
        $reason = in_array($operation, ['cancel', 'close-short'], true);
        $copy = $operation === 'copy';
        PurchasePlanData::allow($input, ['site_id', 'version', ...($reason ? ['reason'] : []), ...($copy ? ['code', 'expected_date'] : [])]);
        $values = Validator::make(['id' => $id, ...$input], ['id' => ['required', 'uuid'], 'site_id' => ['required', 'uuid', 'exists:sites,id'],
            'version' => ['required', 'integer', 'min:1'],
            ...($reason ? ['reason' => ['required', 'string', 'max:1000', 'regex:/\S/u']] : []),
            ...($copy ? ['code' => ['required', 'string', 'max:60', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D'], 'expected_date' => PurchasePlanData::dateRules()] : []),
        ])->validate();
        unset($values['id']);
        $values['version'] = PurchasePlanData::version($values['version']);
        if ($copy) {
            $values['code'] = strtoupper($values['code']);
        }
        if ($reason) {
            $values['reason'] = trim($values['reason']);
        }

        return $values;
    }

    private function lockSite(User $actor, string $siteId): void
    {
        $this->access->authorize($actor, 'purchase-plans.manage', $siteId);
        $site = Site::query()->lockForUpdate()->findOrFail($siteId);
        if (! $site->is_active) {
            throw new DomainError('PURCHASE_SITE_INACTIVE', 'Điểm nhận đã ngừng hoạt động.');
        }
    }

    private function assertScopeVersion(PurchasePlan $plan, string $siteId, ?int $version): void
    {
        if ($plan->site_id !== $siteId) {
            throw new DomainError('PURCHASE_PLAN_SITE_IMMUTABLE', 'Phiếu thuộc điểm khác. Không chuyển điểm của phiếu đã tạo.');
        }
        if ($plan->version !== $version) {
            throw new DomainError('PURCHASE_PLAN_VERSION_CONFLICT', 'Phiếu đã thay đổi. Hãy đọc lại trước khi tiếp tục.', 409, ['current_version' => $plan->version]);
        }
    }

    /** @param list<string> $statuses */
    private function requireStatus(PurchasePlan $plan, array $statuses): void
    {
        if (! in_array($plan->status, $statuses, true)) {
            throw new DomainError('PURCHASE_PLAN_STATE_INVALID', 'Trạng thái hiện tại không cho phép thao tác này.', 409, ['current_status' => $plan->status]);
        }
    }

    /** @param list<array<string, mixed>> $lines */
    private function activeCatalog(string $supplierId, array $lines): void
    {
        $products = Product::query()->whereIn('id', array_column($lines, 'product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $supplier = Supplier::query()->whereKey($supplierId)->lockForUpdate()->first();
        if (! $supplier?->is_active) {
            throw ValidationException::withMessages(['supplier_id' => 'Nhà cung cấp đã ngừng dùng.']);
        }
        foreach ($lines as $index => $line) {
            if (! $products->get((string) $line['product_id'])?->is_active) {
                throw ValidationException::withMessages(['lines.'.$index.'.product_id' => 'Sản phẩm đã ngừng dùng.']);
            }
        }
    }

    /** @param list<array<string, mixed>> $lines
     * @return array<string, string>
     */
    private function costs(array $lines): array
    {
        $costs = [];
        foreach ($lines as $line) {
            if (($line['optional_expected_cost'] ?? null) !== null) {
                $costs[(string) $line['product_id']] = (string) $line['optional_expected_cost'];
            }
        }
        ksort($costs);

        return $costs;
    }

    /** @return array<string, mixed> */
    private function result(PurchasePlan $plan): array
    {
        return ['document_id' => $plan->id, 'status' => $plan->status, 'version' => $plan->version];
    }

    /** @param array<string, mixed> $result */
    private function authorizeResult(User $actor, array $result): void
    {
        $this->reads->plan($actor, PurchasePlan::query()->whereKey($result['document_id'])->firstOrFail());
    }

    /** @param Closure(): array<string, mixed> $command
     * @return array<string, mixed>
     */
    private function uniqueCode(Closure $command): array
    {
        try {
            return $command();
        } catch (QueryException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062 && str_contains($error->getMessage(), 'purchase_plans_code_unique')) {
                throw ValidationException::withMessages(['code' => 'Mã phiếu dự kiến đã tồn tại.']);
            }
            throw $error;
        }
    }
}
