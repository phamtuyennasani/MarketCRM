<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Cutover;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\TestSchemaLifecycle;

abstract class CutoverApiTestCase extends CutoverCommandTestCase
{
    use AuthenticatesApiDevice;

    /** @param list<string> $permissions */
    protected function adapterActor(array $permissions): User
    {
        $actor = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $actor->roles()->attach($role);
        $actor->sites()->attach($this->site);

        return $actor;
    }

    /** Every business, claim and outbox row stays in the digest; only token activity is ignored.
     * @return array<string,string>
     */
    protected function adapterDigest(): array
    {
        $tables = TestSchemaLifecycle::tableListing(DB::connection());
        sort($tables, SORT_STRING);
        $result = [];
        foreach ($tables as $table) {
            $rows = [];
            foreach (DB::table($table)->get() as $record) {
                $row = (array) $record;
                if (in_array($table, ['auth_devices', 'personal_access_tokens'], true)) {
                    unset($row['last_seen_at'], $row['last_used_at'], $row['updated_at']);
                }
                ksort($row, SORT_STRING);
                $rows[] = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            sort($rows, SORT_STRING);
            $result[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $result;
    }

    /** @param array<string,string> $before */
    protected function assertAdapterUnchanged(array $before): void
    {
        $this->assertSame($before, $this->adapterDigest());
    }

    /** @param array<array-key,mixed> $value */
    protected function assertNoPrivateCutoverFacts(array $value): void
    {
        foreach ($value as $key => $child) {
            $this->assertNotContains($key, ['claims', 'payload_hash', 'result_payload', 'source_manifest', 'book_rows', 'actual_rows', 'lock_ids']);
            if (is_array($child)) {
                $this->assertNoPrivateCutoverFacts($child);
            }
        }
    }

    protected function actualActivatedPeriod(): string
    {
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $this->freezeCutover();
        $period = $this->nextCutoverPeriod();
        $this->activateCutover($period);
        config(['payments.enabled' => true]);

        return $period;
    }
}
