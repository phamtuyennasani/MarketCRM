<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Inventory\Services\LotValuationRequests;
use Illuminate\Console\Command;

final class RecoverLotValuations extends Command
{
    protected $signature = 'crm:recover-lot-valuations {--limit=100} {--retry-failed : Thử lại yêu cầu lỗi cuối của phiên bản giá hiện hành}';

    protected $description = 'Phục hồi yêu cầu định giá lô còn chờ hoặc đã hết lease';

    public function handle(LotValuationRequests $requests): int
    {
        $limit = $this->option('limit');
        if (! is_string($limit) || ! ctype_digit($limit) || (int) $limit < 1 || (int) $limit > 1000) {
            $this->error('limit phải từ 1 đến 1000.');

            return self::INVALID;
        }
        $this->line(json_encode($requests->recover((int) $limit, retryFailed: (bool) $this->option('retry-failed')), JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
