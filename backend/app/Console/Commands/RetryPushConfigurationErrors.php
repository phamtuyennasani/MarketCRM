<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Notifications\Actions\RecoverNotificationOutbox;
use Illuminate\Console\Command;

final class RetryPushConfigurationErrors extends Command
{
    protected $signature = 'crm:retry-push-config-errors';

    protected $description = 'Đưa các push delivery lỗi CONFIGURATION_ERROR về hàng đợi RETRY sau khi cập nhật cấu hình Firebase';

    public function handle(RecoverNotificationOutbox $recovery): int
    {
        $count = $recovery->retryConfigurationFailures();
        $this->line(json_encode(['requeued' => $count], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
