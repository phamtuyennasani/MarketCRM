<?php

namespace Tests\Feature\Payments\Cutover;

use App\Models\AuditLog;
use App\Models\ReceivableCutoverBatch;
use App\Models\RequestResult;
use App\Models\SitePaymentSetting;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class AtomicityTest extends CutoverCommandTestCase
{
    public static function phases(): iterable
    {
        yield 'prepare' => ['prepare'];
        yield 'freeze' => ['freeze'];
        yield 'activate' => ['activate'];
    }

    #[DataProvider('phases')]
    public function test_fault_after_both_metadata_writes_rolls_back_entire_transition_and_retry_uses_same_key(string $phase): void
    {
        $this->stock();
        $action = PrepareCutover::class;
        $input = ['site_id' => $this->site->id, 'code' => 'FAULT-CUTOVER', 'source_note' => 'Căn cứ kiểm tra rollback.'];
        if ($phase !== 'prepare') {
            $this->prepareCutover();
            $this->closeLegacy();
            $action = FreezeLegacy::class;
            $input = $this->freezeInput();
            if ($phase === 'activate') {
                $this->freezeCutover();
                $action = ActivateCutover::class;
                $input = $this->activateInput($this->nextCutoverPeriod());
            }
        }
        $beforeBatch = ReceivableCutoverBatch::query()->first()?->attributesToArray();
        $beforeSetting = SitePaymentSetting::query()->first()?->attributesToArray();
        $beforeAudit = AuditLog::query()->count();
        $armed = true;
        DB::listen(static function (QueryExecuted $query) use (&$armed): void {
            if ($armed && $query->connectionName === 'mysql' && str_starts_with(strtolower($query->sql), 'insert into `audit_logs`')) {
                $armed = false;
                throw new RuntimeException('injected-after-cutover-metadata-and-audit-write');
            }
        });
        try {
            app($action)->handle($this->actor, 'cutover-fault-key', $input);
            $this->fail('Expected injected failure.');
        } catch (RuntimeException $error) {
            $this->assertSame('injected-after-cutover-metadata-and-audit-write', $error->getMessage());
        }
        $this->assertSame($beforeBatch, ReceivableCutoverBatch::query()->first()?->attributesToArray());
        $this->assertSame($beforeSetting, SitePaymentSetting::query()->first()?->attributesToArray());
        $this->assertSame($beforeAudit, AuditLog::query()->count());
        $this->assertFalse(RequestResult::query()->where('request_key', 'cutover-fault-key')->exists());
        $this->assertSame(0, DB::transactionLevel());
        $result = app($action)->handle($this->actor, 'cutover-fault-key', $input);
        $this->assertSame(match ($phase) {
            'prepare' => 'PREPARING', 'freeze' => 'LEGACY_FROZEN', 'activate' => 'ACTIVE'
        }, $result['state']);
        $this->assertSame(1, RequestResult::query()->where('request_key', 'cutover-fault-key')->count());
        $this->assertSame($beforeAudit + 2, AuditLog::query()->count());
    }
}
