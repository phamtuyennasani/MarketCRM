<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Payments\Refunds\Queries\RefundReconciliation;
use Illuminate\Console\Command;

final class ReconcileRefunds extends Command
{
    protected $signature = 'crm:reconcile-refunds';

    protected $description = 'Đối chiếu nguồn trả/đảo, giảm nợ, nghĩa vụ hoàn, lần giao và thực chi trong snapshot chỉ đọc';

    public function handle(RefundReconciliation $reconcile): int
    {
        if (config('crm.schema_profile') !== 'full') {
            $this->error('Nghiệp vụ hoàn tiền không khả dụng trong profile core.');

            return self::FAILURE;
        }
        $result = $reconcile->reconcile();
        if ($result['ok']) {
            $this->info('Nguồn trả, công nợ và tiến độ chi hoàn khớp: không có sai lệch.');

            return self::SUCCESS;
        }
        $this->error('Phát hiện '.count($result['mismatches']).' sai lệch. Lệnh chỉ đọc, không sửa dữ liệu.');
        $this->table(['code', 'id'], $result['mismatches']);

        return self::FAILURE;
    }
}
