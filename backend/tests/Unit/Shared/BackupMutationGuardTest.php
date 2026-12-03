<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Modules\Inventory\Jobs\RebuildLotValuation;
use App\Modules\Inventory\Notifications\CostReminderSourceResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Backup\MutationGuard;

final class BackupMutationGuardTest extends TestCase
{
    private const string START = '2026-12-02T17:59:59Z';

    private const string END = '2026-12-02T18:00:01Z';

    public function test_application_allows_only_exact_fixture_auth_usage_timestamps(): void
    {
        $before = $this->snapshot();
        $after = $before;
        $after['personal_access_tokens']['token']['last_used_at'] = '2026-12-02 18:00:00';
        $after['personal_access_tokens']['token']['updated_at'] = '2026-12-02 18:00:00';
        $counts = $this->compare($before, $after, 'application');
        self::assertSame(1, $counts['allowed_updates']);
        self::assertSame(0, $counts['allowed_insertions']);
    }

    public function test_recovery_allows_linked_new_run_and_pointer_but_preserves_cost_and_lot_version(): void
    {
        $before = $this->snapshot();
        $after = $before;
        $after['lot_valuation_runs']['zero-run'] = ['id' => 'zero-run', 'request_id' => self::id(20), 'lot_id' => 'lot-zero', 'cost_version_id' => 'cost-zero', 'unit_cost_snapshot' => '0.0000'];
        $after['lots']['zero']['current_valuation_run_id'] = 'zero-run';
        $after['lots']['zero']['updated_at'] = '2026-12-02 18:00:00';
        $after['lot_valuation_requests']['zero']['status'] = 'COMPLETED';
        $after['lot_valuation_requests']['zero']['completed_at'] = '2026-12-02 18:00:00';
        $after['lot_valuation_rows']['zero'] = ['id' => 'row-zero', 'run_id' => 'zero-run', 'lot_id' => 'lot-zero', 'unit_cost_snapshot' => '0.0000'];
        $after['jobs'] = [];
        $counts = $this->compare($before, $after, 'recovery');
        self::assertSame(2, $counts['allowed_insertions']);
        self::assertSame(2, $counts['allowed_updates']);
        self::assertSame(1, $counts['allowed_deletions']);
    }

    public function test_current_daily_reminder_is_allowed_only_with_signed_actor_site_reference(): void
    {
        $before = $this->snapshot();
        $after = $before;
        $reference = ['id' => 'actor', 'version' => 1, 'local_date' => '2026-12-03', 'site_ids' => ['site-a']];
        $after['notification_events']['daily'] = ['id' => 'daily', 'type' => CostReminderSourceResolver::TYPE, 'category' => 'cost',
            'event_key' => CostReminderSourceResolver::eventKey('actor', '2026-12-03'), 'source_ref' => json_encode($reference), 'site_ids' => '["site-a"]', 'recipient_ids' => '["actor"]'];
        $after['notification_inbox']['daily'] = ['id' => 'daily-inbox', 'event_id' => 'daily', 'user_id' => 'actor', 'source_ref' => json_encode($reference), 'category' => 'cost', 'read_at' => null, 'recipient_sequence' => 2];
        $after['notification_cursors']['actor']['last_sequence'] = 2;
        self::assertSame(2, $this->compare($before, $after, 'recovery')['allowed_insertions']);
    }

    #[DataProvider('forbidden')]
    public function test_unexpected_business_identity_or_permission_changes_fail_closed(string $case): void
    {
        $before = $this->snapshot();
        $after = $before;
        match ($case) {
            'ledger' => $after['stock_movements']['movement']['qty_delta'] = '2.000',
            'balance' => $after['stock_balances']['balance']['qty'] = '2.000',
            'document' => $after['sales']['sale']['status'] = 'VOIDED',
            'cost-version' => $after['lot_cost_versions']['cost']['unit_cost'] = '0.0000',
            'lot-version' => $after['lots']['zero']['version'] = 3,
            'lot-current-cost' => $after['lots']['zero']['current_cost_version_id'] = 'forged-cost',
            'snapshot' => $after['shift_close_snapshots']['snapshot']['payload'] = 'changed',
            'request-result' => $after['request_results']['result']['result_payload'] = 'changed',
            'export' => $after['report_exports']['export']['csv_content'] = 'changed',
            'audit' => $after['audit_logs']['new'] = ['id' => 'new', 'action' => 'unexplained'],
            'permission' => $after['site_user']['assignment']['site_id'] = 'other-site',
            'unknown-token' => $after['personal_access_tokens']['token']['tokenable_id'] = 'other-actor',
            'old-valuation' => $after['lot_valuation_runs']['old']['unit_cost_snapshot'] = '0.0000',
            'new-price-request' => $after['lot_valuation_requests']['new'] = ['id' => self::id(99), 'lot_id' => 'lot-zero', 'cost_version_id' => 'cost-zero'],
        };
        $this->expectException(RuntimeException::class);
        $this->compare($before, $after, 'recovery');
    }

    public static function forbidden(): iterable
    {
        foreach (['ledger', 'balance', 'document', 'cost-version', 'lot-version', 'lot-current-cost', 'snapshot', 'request-result', 'export', 'audit', 'permission', 'unknown-token', 'old-valuation', 'new-price-request'] as $case) {
            yield $case => [$case];
        }
    }

    public function test_verify_must_be_a_complete_noop_even_for_normally_allowed_auth_usage(): void
    {
        $before = $this->snapshot();
        self::assertSame(0, $this->compare($before, $before, 'verify')['allowed_updates']);
        $after = $before;
        $after['personal_access_tokens']['token']['last_used_at'] = '2026-12-02 18:00:00';
        $this->expectException(RuntimeException::class);
        $this->compare($before, $after, 'verify');
    }

    private function compare(array $before, array $after, string $phase): array
    {
        return MutationGuard::compare($before, $after, $phase, ['actors' => [['id' => 'actor'], ['id' => 'other']], 'site_ids' => ['source' => 'site-a', 'destination' => 'site-b'],
            'valuation' => ['request_ids' => [self::id(20), self::id(21)]], 'notifications' => ['event_ids' => ['original-event']], 'crypto' => ['installation_id' => 'installation']],
            ['tokens' => ['7' => 'actor'], 'devices' => ['device' => 'actor']], self::START, self::END);
    }

    private function snapshot(): array
    {
        $snapshot = ['personal_access_tokens' => ['token' => ['id' => 7, 'tokenable_id' => 'actor', 'tokenable_type' => 'App\\Models\\User', 'token' => 'hash', 'last_used_at' => null, 'updated_at' => '2026-12-01 00:00:00']],
            'auth_devices' => ['device' => ['id' => 'device', 'user_id' => 'actor', 'token_id' => 7, 'last_seen_at' => null, 'updated_at' => '2026-12-01 00:00:00']],
            'lots' => ['zero' => ['id' => 'lot-zero', 'current_cost_version_id' => 'cost-zero', 'current_valuation_run_id' => null, 'version' => 2, 'updated_at' => '2026-12-01 00:00:00']],
            'lot_valuation_requests' => ['zero' => ['id' => self::id(20), 'lot_id' => 'lot-zero', 'cost_version_id' => 'cost-zero', 'status' => 'PENDING', 'completed_at' => null]],
            'lot_valuation_runs' => ['old' => ['id' => 'old-run', 'request_id' => self::id(21), 'lot_id' => 'lot-main', 'cost_version_id' => 'cost-main', 'unit_cost_snapshot' => '12000.0000']],
            'lot_valuation_rows' => [], 'jobs' => ['job' => ['id' => 1, 'payload' => json_encode(['displayName' => RebuildLotValuation::class, 'data' => ['commandName' => RebuildLotValuation::class, 'command' => 's:36:"'.self::id(20).'";']])]],
            'notification_events' => ['event' => ['id' => 'original-event', 'source_ref' => '{}', 'recipient_ids' => '["actor"]']],
            'notification_inbox' => ['original' => ['id' => 'original-inbox', 'event_id' => 'original-event', 'user_id' => 'actor', 'recipient_sequence' => 1]],
            'notification_cursors' => ['actor' => ['user_id' => 'actor', 'last_sequence' => 1]], 'notification_deliveries' => [], 'push_installations' => [],
            'stock_movements' => ['movement' => ['id' => 'movement', 'qty_delta' => '1.000']], 'stock_balances' => ['balance' => ['id' => 'balance', 'qty' => '1.000']],
            'sales' => ['sale' => ['id' => 'sale', 'status' => 'POSTED']], 'lot_cost_versions' => ['cost' => ['id' => 'cost', 'unit_cost' => '12000.0000']],
            'shift_close_snapshots' => ['snapshot' => ['id' => 'snapshot', 'payload' => 'unchanged']], 'request_results' => ['result' => ['id' => 'result', 'result_payload' => 'unchanged']],
            'report_exports' => ['export' => ['id' => 'export', 'csv_content' => 'unchanged']], 'audit_logs' => [], 'site_user' => ['assignment' => ['site_id' => 'site-a', 'user_id' => 'actor']]];
        ksort($snapshot, SORT_STRING);

        return $snapshot;
    }

    private static function id(int $number): string
    {
        return '12345678-1234-4234-8234-'.str_pad((string) $number, 12, '0', STR_PAD_LEFT);
    }
}
