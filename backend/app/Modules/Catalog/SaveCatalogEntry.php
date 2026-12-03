<?php

namespace App\Modules\Catalog;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Payments\Contracts\CustomerFinancialInitialization;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SaveCatalogEntry
{
    public function __construct(private CommandRunner $commands, private CatalogAccess $access, private AuditWriter $audit, private Clock $clock, private CustomerFinancialInitialization $financialInitialization) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, CatalogKind $kind, array $input, string $requestKey, ?string $id = null, ?string $siteId = null): array
    {
        Validator::make(['id' => $id, 'site_id' => $siteId, 'request_key' => $requestKey], [
            'id' => ['nullable', 'uuid'], 'site_id' => ['nullable', 'uuid', 'exists:sites,id'],
            'request_key' => ['required', 'string', 'max:128', 'regex:/\A[\x21-\x7e]+\z/D'],
        ])->validate();
        $creating = $id === null;
        $data = CatalogData::from($kind, $input, $creating);
        $context = new CommandContext($actor->id, 'catalog.'.$kind->value.'.save', $requestKey, $siteId);

        try {
            return $this->commands->run($context, ['id' => $id, 'fields' => $data->fields, 'version' => $data->version, 'confirm_duplicate_phone' => $data->confirmDuplicatePhone], function () use ($actor, $kind, $data, $id, $creating, $siteId, $context): array {
                $this->access->authorizeWrite($actor->fresh(), $kind, $creating, $siteId);
                $financialContext = $creating && $kind === CatalogKind::Customers
                    ? $this->financialInitialization->beforeCreate($actor, $siteId, $context) : null;
                if ($financialContext !== null) {
                    // A financial site lock may have waited while a manager revoked creation rights.
                    $this->access->authorizeWrite($actor->fresh(), $kind, true, $siteId);
                }
                $record = $creating ? new ($kind->model()) : $kind->model()::query()->lockForUpdate()->findOrFail($id);
                if (! $creating && $record->version !== $data->version) {
                    throw new DomainError('CATALOG_VERSION_CONFLICT', 'Danh mục đã thay đổi. Vui lòng đọc lại trước khi lưu.', 409, ['current' => CatalogResource::entry($kind, $record, $siteId)]);
                }
                $before = $creating ? [] : CatalogResource::entry($kind, $record, $siteId);
                if ($record instanceof Product && $data->fields['image_attachment_id'] !== null) {
                    $image = Attachment::query()->whereKey($data->fields['image_attachment_id'])->first();
                    if (! $image || $image->purpose !== 'PRODUCT_IMAGE' || $image->site_id !== null || ($image->owner_user_id !== $actor->id && $record->image_attachment_id !== $image->id)) {
                        throw ValidationException::withMessages(['image_attachment_id' => 'Ảnh phải do bạn tải lên hoặc đang thuộc sản phẩm này.']);
                    }
                }
                if ($record instanceof Customer) {
                    $phone = PhoneNumber::normalize($data->fields['phone']);
                    if ($phone !== null && ($creating || $phone !== $record->phone_normalized) && ! $data->confirmDuplicatePhone) {
                        $duplicates = Customer::query()->where('phone_normalized', $phone)->when($id, fn ($query) => $query->whereKeyNot($id))->limit(5)->get();
                        if ($duplicates->isNotEmpty()) {
                            $details = ['duplicate_count' => $duplicates->count()];
                            try {
                                $this->access->authorizeView($actor->fresh(), $kind, $siteId);
                                $details['duplicates'] = $duplicates->map(fn ($customer) => $customer->only(['id', 'code', 'name', 'phone', 'is_active']))->all();
                            } catch (AuthorizationException) {
                                // Creation permission alone does not grant access to other customers' personal data.
                            }
                            throw new DomainError('CUSTOMER_PHONE_DUPLICATE', 'Có khách hàng cùng số điện thoại. Hãy kiểm tra và xác nhận tạo hồ sơ riêng.', 409, [
                                ...$details,
                            ]);
                        }
                    }
                    $record->phone_normalized = $phone;
                }
                $record->fill($data->fields);
                $record->version = $creating ? 1 : $record->version + 1;
                $record->save();
                if ($record instanceof Customer && $financialContext !== null) {
                    $this->financialInitialization->afterCreate($actor, $record, $financialContext, $context);
                }
                $entry = CatalogResource::entry($kind, $record, $siteId);
                $this->audit->record($context, 'catalog.'.$kind->value.'.saved', $before, $entry, $record->id);

                return ['document_id' => $record->id, 'status' => $record->is_active ? 'ACTIVE' : 'INACTIVE', 'version' => $record->version,
                    'posted_at' => $this->clock->now()->format('Y-m-d\TH:i:s.u\Z'), 'entry' => $entry];
            }, function () use ($actor, $kind, $creating, $siteId): void {
                $this->access->authorizeResult($actor->fresh(), $kind, $creating, $siteId);
            });
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062 && str_contains($exception->getMessage(), $kind->value.'_code_unique')) {
                throw ValidationException::withMessages(['code' => 'Mã danh mục đã tồn tại.']);
            }
            throw $exception;
        }
    }
}
