<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Cash\Queries\CashReconciliation;
use App\Support\Errors\DomainError;
use Illuminate\Console\Command;

final class ReconcileCash extends Command
{
    protected $signature = 'crm:reconcile-cash';

    protected $description = 'Đối chiếu nguồn tiền, sổ quỹ và số dư bằng snapshot chỉ đọc';

    public function handle(CashReconciliation $cash): int
    {
        try {
            $result = $cash->reconcile();
        } catch (DomainError $error) {
            $this->error($error->errorCode.': '.$error->getMessage());

            return self::FAILURE;
        }
        if ($result['ok']) {
            $this->info('Quỹ khớp nguồn và sổ: không có sai lệch.');

            return self::SUCCESS;
        }
        $this->error('Phát hiện '.count($result['mismatches']).' sai lệch quỹ. Lệnh chỉ đọc và không sửa số dư.');
        $this->table(['code', 'document_id'], array_map(fn (array $row): array => [$row['code'], $row['id']], $result['mismatches']));

        return self::FAILURE;
    }
}
