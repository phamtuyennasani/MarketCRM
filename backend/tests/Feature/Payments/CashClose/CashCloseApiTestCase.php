<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashHandover;
use App\Models\CashHandoverLine;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\TestSchemaLifecycle;

abstract class CashCloseApiTestCase extends CashCloseCommandTestCase
{
    use AuthenticatesApiDevice;

    /** @param list<string> $permissions */
    protected function cashActor(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $user->roles()->attach($role);
        $user->sites()->attach($this->site);

        return $user;
    }

    /** Real completed paired count and sent handover; no fabricated cash/source history.
     * @return array{CashHandover,CashHandoverLine}
     */
    protected function sentHandover(User $receiver, string $amount = '500000'): array
    {
        $this->collect('500000');
        $count = $this->closeCashCount($this->beginCashCount());
        $created = app(CreateCashHandover::class)->handle($this->actor, 'adapter-create-handover', [
            'cash_count_id' => $count->id, 'expected_version' => $count->version]);
        $lines = [['destination_type' => 'NEXT_SHIFT', 'recipient_id' => $receiver->id, 'amount' => $amount]];
        if ($amount !== '500000') {
            $lines[] = ['destination_type' => 'RETAINED', 'recipient_id' => $this->actor->id, 'amount' => (string) (500000 - (int) $amount)];
        }
        app(SendCashHandover::class)->handle($this->actor, 'adapter-send-handover', [
            'handover_id' => $created['document_id'], 'expected_version' => 1, 'lines' => $lines]);

        return [CashHandover::query()->whereKey($created['document_id'])->firstOrFail(),
            CashHandoverLine::query()->where('handover_id', $created['document_id'])->where('recipient_id', $receiver->id)->firstOrFail()];
    }

    /** Ignore auth usage timestamps only; retain every business/claim/outbox row.
     * @return array<string,array{count:int,sha256:string}>
     */
    protected function httpDigests(): array
    {
        $tables = TestSchemaLifecycle::tableListing(DB::connection());
        sort($tables, SORT_STRING);
        $result = [];
        foreach ($tables as $table) {
            $rows = [];
            foreach (DB::table($table)->get() as $record) {
                $row = (array) $record;
                if ($table === 'auth_devices') {
                    unset($row['last_seen_at'], $row['updated_at']);
                }
                if ($table === 'personal_access_tokens') {
                    unset($row['last_used_at'], $row['updated_at']);
                }
                ksort($row, SORT_STRING);
                $rows[] = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            sort($rows, SORT_STRING);
            $result[$table] = ['count' => count($rows), 'sha256' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
        }

        return $result;
    }
}
