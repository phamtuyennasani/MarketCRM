<?php

namespace Database\Seeders;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\Site;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use DateTimeZone;
use Illuminate\Database\Seeder;
use LogicException;

/** Explicit opt-in demo stock. Never invoked by the normal account seeder. */
class DevelopmentOpeningSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('DevelopmentOpeningSeeder is restricted to local or isolated testing environments.');
        }
        if (app()->environment('testing')) {
            app(TestDatabaseGuard::class)->assertSafe();
        }
        $actor = User::query()->where('email', 'manager@marketcrm.test')->firstOrFail();
        $products = Product::query()->whereIn('code', ['DEMO_CA_CHUA', 'DEMO_CAI_XANH'])->get()->keyBy('code');
        if ($products->count() !== 2) {
            throw new LogicException('Run DevelopmentSeeder first to prepare demo accounts and products.');
        }
        $openingAt = app(Clock::class)->now()->setTimezone(new DateTimeZone('UTC'))->modify('-1 day')->format('Y-m-d\TH:i:s.u\Z');
        $line = fn (string $lot, string $product, string $qty, string $condition = 'SELLABLE') => [
            'lot_code' => $lot, 'product_id' => $products[$product]->id, 'condition' => $condition,
            'qty' => $qty, 'fifo_estimation_reason' => 'Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.',
        ];
        foreach (['D01', 'D02', 'D03', 'D04'] as $code) {
            $site = Site::query()->where('code', $code)->firstOrFail();
            if ($site->opening_status === 'READY_TO_OPERATE') {
                $this->command?->line($code.': đã sẵn sàng, giữ nguyên dữ liệu hiện có.');

                continue;
            }
            // Do not overwrite or approve any existing draft, including one left
            // after an interrupted seed. It must be reviewed through the CRM.
            if (OpeningBalance::query()->where('site_id', $site->id)->exists()) {
                throw new LogicException($code.': đã có chứng từ tồn đầu; xem lại trên CRM trước khi tiếp tục.');
            }
            $lines = match ($code) {
                'D01' => [$line('DEMO-LOT-CA-CHUA', 'DEMO_CA_CHUA', '12.500'), $line('DEMO-LOT-CA-CHUA', 'DEMO_CA_CHUA', '0.500', 'HOLD')],
                'D02' => [['lot_id' => Lot::query()->where('lot_code', 'DEMO-LOT-CA-CHUA')->firstOrFail()->id, 'condition' => 'SELLABLE', 'qty' => '4.000'], $line('DEMO-LOT-CAI-D02', 'DEMO_CAI_XANH', '2.250')],
                'D03' => [],
                'D04' => [$line('DEMO-LOT-CAI-D04', 'DEMO_CAI_XANH', '5.000', 'HOLD')],
            };
            $saved = app(SaveOpeningBalance::class)->handle($actor, 'demo-opening-save-'.$code, [
                'site_id' => $site->id, 'code' => 'DEMO-OPENING-'.$code, 'opening_at' => $openingAt,
                'lines' => $lines, 'counted_total_qty' => match ($code) {
                    'D01' => '13.000', 'D02' => '6.250', 'D03' => '0.000', 'D04' => '5.000'
                },
                'count_confirmed' => true, 'notes' => 'Dữ liệu DEMO cho phát triển và kiểm tra CRM, không phải số dư thật.',
            ]);
            app(PostOpeningBalance::class)->handle($actor, 'demo-opening-post-'.$code, ['opening_balance_id' => $saved['document_id'], 'version' => $saved['version']]);
            $this->command?->line($code.': đã ghi tồn DEMO qua action và chuyển sẵn sàng.');
        }
    }
}
