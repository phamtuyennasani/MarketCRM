<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;

/** Financial actions own transactions; bulk SQL is checked by reconcile. */
abstract class FinancialRecord extends CrmModel
{
    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            if (DB::connection($record->getConnectionName())->transactionLevel() < 1) {
                throw new DomainError('FINANCIAL_TRANSACTION_REQUIRED', 'Cập nhật tài chính phải nằm trong giao dịch nghiệp vụ.');
            }
            $record->guardFinancialUpdate();
        });
        static::deleting(fn () => throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Không xóa lịch sử tài chính; hãy dùng chứng từ điều chỉnh.'));
    }

    protected function guardFinancialUpdate(): void
    {
        $identity = array_intersect(['id', 'site_id', 'customer_id'], array_keys($this->getOriginal()));
        if ($this->isDirty($identity)) {
            throw new DomainError('FINANCIAL_IDENTITY_IMMUTABLE', 'Không thay đổi định danh hoặc phạm vi của bản ghi tài chính.');
        }
    }

    /** @param list<string> $allowed */
    protected function onlyFinancialChanges(array $allowed): void
    {
        if (array_diff(array_keys($this->getDirty()), [...$allowed, 'updated_at']) !== []) {
            throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Nguồn đã ghi sổ không được sửa trực tiếp.');
        }
    }
}
