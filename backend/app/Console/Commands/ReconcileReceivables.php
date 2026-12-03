<?php

namespace App\Console\Commands;

use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;
use Illuminate\Console\Command;

final class ReconcileReceivables extends Command
{
    protected $signature = 'crm:reconcile-receivables';

    protected $description = 'Đối chiếu nguồn, sổ công nợ và số dư trong một snapshot chỉ đọc';

    public function handle(ReconcileReceivablesQuery $reconcile): int
    {
        if (config('crm.schema_profile') !== 'full') {
            $this->error('Module công nợ không khả dụng trong profile core.');

            return self::FAILURE;
        }
        $issues = $reconcile->read();
        if ($issues === []) {
            $this->info('Công nợ khớp nguồn và số dư: không có sai lệch.');

            return self::SUCCESS;
        }
        $this->error('Phát hiện '.count($issues).' sai lệch công nợ. Lệnh chỉ đọc, không sửa dữ liệu.');
        $this->table(['document_id', 'reason'], array_map(fn (array $issue) => [$issue['document_id'], $issue['reason']], $issues));

        return self::FAILURE;
    }
}
