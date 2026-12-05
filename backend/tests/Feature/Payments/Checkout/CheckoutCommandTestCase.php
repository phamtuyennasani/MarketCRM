<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Models\CashSession;
use App\Models\CustomerSiteAccount;
use App\Models\User;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Actions\PreviewDebtCollection;
use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payments\Cash\CashTestCase;
use Tests\Support\TestSchemaLifecycle;

/** Committed action fixtures, shared with the actual-process concurrency tests. */
abstract class CheckoutCommandTestCase extends CashTestCase
{
    protected CashSession $checkoutSession;

    protected function prepareCheckout(string $debt = '1000000'): void
    {
        $this->frozen();
        $this->opening($debt, 'checkout-command-opening');
        $this->activateFixture();
        $this->checkoutSession = $this->openCash(key: 'checkout-command-open');
        $this->shift = $this->checkoutSession->shift_id;
    }

    protected function account(): CustomerSiteAccount
    {
        return CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->where('site_id', $this->site->id)->sole();
    }

    /** @return array<string,mixed> */
    protected function checkoutInput(string $tendered = '250000', string $kind = 'WHOLESALE', string $qty = '10', string $price = '40000'): array
    {
        return [...$this->input($qty, $price), 'sale_kind' => $kind,
            'customer_id' => $kind === 'WHOLESALE' ? $this->customer->id : null, 'amount_tendered' => $tendered];
    }

    /** @return array<string,mixed> */
    protected function collectionInput(string $tendered = '500000'): array
    {
        return ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'customer_id' => $this->customer->id, 'amount_tendered' => $tendered];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    protected function confirmCheckout(array $input, ?User $actor = null): array
    {
        $actor ??= $this->actor;

        return [...$input, 'preview_token' => app(PreviewSale::class)->handle($actor, $input)['preview_token']];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    protected function confirmCollection(array $input, ?User $actor = null): array
    {
        $actor ??= $this->actor;
        $preview = app(PreviewDebtCollection::class)->handle($actor, $input);
        $this->assertTrue($preview['can_post']);

        return [...$input, 'preview_token' => $preview['preview_token']];
    }

    /** @return array<string,mixed> */
    protected function checkout(string $tendered = '250000', string $key = 'checkout-command'): array
    {
        return app(PostSale::class)->handle($this->actor, $key, $this->confirmCheckout($this->checkoutInput($tendered)));
    }

    /** @return array<string,mixed> */
    protected function collect(string $tendered = '500000', string $key = 'collection-command'): array
    {
        return app(CollectDebt::class)->handle($this->actor, $key, $this->confirmCollection($this->collectionInput($tendered)));
    }

    /** @param list<string>|null $tables @return array<string,array{count:int,sha256:string}> */
    protected function rowDigests(?array $tables = null): array
    {
        $tables ??= TestSchemaLifecycle::tableListing(DB::connection());
        sort($tables, SORT_STRING);
        $result = [];
        foreach ($tables as $table) {
            $rows = [];
            foreach (DB::table($table)->get() as $record) {
                $row = (array) $record;
                ksort($row, SORT_STRING);
                $rows[] = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            sort($rows, SORT_STRING);
            $result[$table] = ['count' => count($rows), 'sha256' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
        }

        return $result;
    }

    protected function assertLedgersReconcile(): void
    {
        $cash = app(CashReconciliation::class)->reconcile();
        $this->assertTrue($cash['ok'], json_encode($cash['mismatches'], JSON_THROW_ON_ERROR));
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
        foreach (['payment_receipts', 'sale_settlement_snapshots'] as $table) {
            $this->assertSame(0, DB::table($table)->where('status', 'POSTING')->count());
        }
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
