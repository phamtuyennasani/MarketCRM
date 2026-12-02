<?php

namespace App\Console\Commands;

use App\Modules\Notifications\Actions\RecoverNotificationOutbox as RecoverOutbox;
use Illuminate\Console\Command;

class RecoverNotificationOutbox extends Command
{
    protected $signature = 'crm:recover-notifications {--limit=100 : Maximum events/deliveries to process}';

    protected $description = 'Khôi phục hộp thư và delivery đang chờ hoặc hết lease';

    public function handle(RecoverOutbox $recovery): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($limit === false) {
            $this->error('limit phải là số nguyên từ 1 đến 1000.');

            return self::INVALID;
        }
        $result = $recovery->run($limit);
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
