<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\TestSchemaLifecycle;

abstract class CorrectionsApiTestCase extends CorrectionsCommandTestCase
{
    use AuthenticatesApiDevice;

    /** @param list<string> $permissions */
    protected function correctionActor(array $permissions, ?Site $site = null): User
    {
        $actor = User::factory()->create();
        $role = Role::factory()->create();
        $ids = Permission::query()->whereIn('code', $permissions)->pluck('id');
        $this->assertCount(count($permissions), $ids);
        $role->permissions()->sync($ids);
        $actor->roles()->attach($role);
        $actor->sites()->attach($site ?? $this->site);

        return $actor;
    }

    /** Ignore only HTTP authentication usage timestamps, never financial facts.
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

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    protected function requestBody(array $input): array
    {
        unset($input['receipt_id'], $input['kind']);

        return $input;
    }

    /** @param array<array-key,mixed> $payload */
    protected function assertSafeRead(array $payload, bool $customers = false, bool $sales = false, bool $cash = false): void
    {
        foreach ($payload as $key => $value) {
            $this->assertNotContains($key, ['before_manifest', 'after_manifest', 'posting_manifest', 'normalized_requested_changes',
                'zero_context', 'original_fingerprint', 'source_fingerprint', 'preview_fingerprint', 'limits', 'posted_balance']);
            if (! $customers) {
                $this->assertNotContains($key, ['customer_id', 'correct_customer_id', 'original_customer_id', 'effective_customer_id',
                    'account_id', 'original_account_id', 'beneficiary_key', 'recipient_reference', 'customer']);
            }
            if (! $sales) {
                $this->assertNotContains($key, ['sale_id', 'source_sale']);
            }
            if (! $cash) {
                $this->assertNotContains($key, ['original_cash_session_id', 'posting_cash_session_id', 'projection_before', 'projection_after']);
            }
            if (is_array($value)) {
                $this->assertSafeRead($value, $customers, $sales, $cash);
            }
        }
    }
}
