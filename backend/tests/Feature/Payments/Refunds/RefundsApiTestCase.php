<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\TestSchemaLifecycle;

abstract class RefundsApiTestCase extends RefundsCommandTestCase
{
    use AuthenticatesApiDevice;

    /** Ignore only authentication usage timestamps, never money, history, request claims or outbox facts.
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

    /** @param list<string> $permissions */
    protected function refundActor(array $permissions, ?Site $site = null): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $user->roles()->attach($role);
        $user->sites()->attach($site ?? $this->site);

        return $user;
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    protected function routeBody(array $input, string ...$identities): array
    {
        foreach ($identities as $identity) {
            unset($input[$identity]);
        }

        return $input;
    }
}
