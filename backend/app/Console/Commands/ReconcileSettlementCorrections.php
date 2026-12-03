<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Payments\Corrections\Queries\SettlementCorrectionReconciliation;
use Illuminate\Console\Command;

final class ReconcileSettlementCorrections extends Command
{
    protected $signature = 'crm:reconcile-settlement-corrections';

    protected $description = 'Đối chiếu chuỗi sửa phiếu, nguồn công nợ và nghĩa vụ hoàn trong snapshot chỉ đọc';

    public function handle(SettlementCorrectionReconciliation $reconcile): int
    {
        if (config('crm.schema_profile') !== 'full') {
            $this->error('Sửa phiếu thu không khả dụng trong profile core.');

            return self::FAILURE;
        }
        $result = $reconcile->reconcile();
        if ($result['ok']) {
            $this->info('Chuỗi sửa phiếu và nghĩa vụ hoàn khớp nguồn: không có sai lệch.');

            return self::SUCCESS;
        }
        $this->error('Phát hiện '.count($result['mismatches']).' sai lệch. Lệnh chỉ đọc, không sửa dữ liệu.');
        $this->table(['code', 'id'], $result['mismatches']);

        return self::FAILURE;
    }
}
