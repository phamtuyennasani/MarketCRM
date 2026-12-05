<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Models\CashSession;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payments\Cash\CashTestCase;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\TestSchemaLifecycle;

abstract class CheckoutApiTestCase extends CashTestCase
{
    use AuthenticatesApiDevice;

    protected CashSession $checkoutCash;

    protected function prepareCashCheckout(string $openingDebt = '1000000'): void
    {
        // Core opening/count/close and financial opening are actual commands.
        // The inherited ACTIVE metadata is only a B19 test fixture.
        $this->frozen();
        $this->opening($openingDebt, 'checkout-api-opening');
        $this->activateFixture();
        $this->checkoutCash = $this->openCash(key: 'checkout-api-open');
        $this->shift = $this->checkoutCash->shift_id;
        $this->authenticateApiDevice($this->actor);
    }

    /** @return array<string,mixed> */
    protected function checkoutInput(string $amount = '250000', string $kind = 'WHOLESALE'): array
    {
        return [...$this->input('10', '40000'), 'sale_kind' => $kind,
            'customer_id' => $kind === 'WHOLESALE' ? $this->customer->id : null, 'amount_tendered' => $amount];
    }

    /** @return array<string,mixed> */
    protected function collectionInput(string $amount = '500000'): array
    {
        return ['site_id' => $this->site->id, 'expected_shift_id' => $this->checkoutCash->shift_id,
            'customer_id' => $this->customer->id, 'amount_tendered' => $amount];
    }

    /** @return array<string,mixed> */
    protected function apiCheckout(string $amount = '250000', string $key = 'checkout-api-post', string $kind = 'WHOLESALE'): array
    {
        $input = $this->checkoutInput($amount, $kind);
        $preview = $this->postJson('/api/v1/sales/preview', $input)->assertOk()->json('data');

        return $this->postJson('/api/v1/sales', [...$input, 'preview_token' => $preview['preview_token']],
            ['Idempotency-Key' => $key])->assertOk()->json();
    }

    /** @return array<string,mixed> */
    protected function apiCollection(string $amount = '500000', string $key = 'collection-api-post'): array
    {
        $input = $this->collectionInput($amount);
        $preview = $this->postJson('/api/v1/debt-collections/preview', $input)->assertOk()->assertJsonPath('data.can_post', true)->json('data');

        return $this->postJson('/api/v1/debt-collections', [...$input, 'preview_token' => $preview['preview_token']],
            ['Idempotency-Key' => $key])->assertOk()->json();
    }

    /** @param list<string> $permissions */
    protected function paymentActor(array $permissions, ?Site $site = null): User
    {
        $actor = User::factory()->create();
        $role = Role::factory()->create();
        $ids = Permission::query()->whereIn('code', $permissions)->pluck('id');
        $this->assertCount(count($permissions), $ids, 'Every requested existing permission must be seeded.');
        $role->permissions()->sync($ids);
        $actor->roles()->attach($role);
        $actor->sites()->attach($site ?? $this->site);

        return $actor;
    }

    /** Row hashes include IDs/counts and every column except the exact optional
     * authentication usage columns. No whole table is ignored.
     *
     * @param  list<string>|null  $tables
     * @return array<string,array{count:int,sha256:string}>
     */
    protected function rowHashes(?array $tables = null, bool $allowHttpUsage = false): array
    {
        $tables ??= TestSchemaLifecycle::tableListing(DB::connection());
        sort($tables, SORT_STRING);
        $result = [];
        foreach ($tables as $table) {
            $rows = [];
            foreach (DB::table($table)->get() as $record) {
                $row = (array) $record;
                if ($allowHttpUsage && $table === 'auth_devices') {
                    unset($row['last_seen_at'], $row['updated_at']);
                }
                if ($allowHttpUsage && $table === 'personal_access_tokens') {
                    unset($row['last_used_at'], $row['updated_at']);
                }
                ksort($row, SORT_STRING);
                $rows[] = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            sort($rows, SORT_STRING);
            $result[$table] = ['count' => count($rows), 'sha256' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
        }

        return $result;
    }

    /** @return array<string,array{count:int,sha256:string}> */
    protected function revenueAndStockRows(): array
    {
        return $this->rowHashes(['sales', 'sale_groups', 'sale_items', 'stock_events', 'stock_movements', 'stock_balances',
            'lots', 'lot_cost_versions', 'sale_settlement_snapshots', 'stock_counts', 'stock_count_lines', 'shift_close_snapshots']);
    }

    /** @param array<array-key,mixed> $payload */
    protected function assertNoCashAggregate(array $payload): void
    {
        foreach ($payload as $key => $value) {
            $this->assertNotContains($key, ['posted_balance', 'cash_before', 'cash_after', 'opening_amount', 'balance_before', 'balance_after']);
            if (is_array($value)) {
                $this->assertNoCashAggregate($value);
            }
        }
    }
}
