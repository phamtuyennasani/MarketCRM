<?php

declare(strict_types=1);

namespace Tests\Support\Backup;

use App\Modules\Inventory\Jobs\RebuildLotValuation;
use App\Modules\Inventory\Notifications\CostReminderSourceResolver;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** A row/column allowlist for the isolated fixture, never a repair routine. */
final class MutationGuard
{
    public static function capture(): array
    {
        $primary = [];
        foreach (DB::select("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.key_column_usage WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_NAME='PRIMARY' ORDER BY TABLE_NAME,ORDINAL_POSITION") as $column) {
            $primary[$column->TABLE_NAME][] = $column->COLUMN_NAME;
        }
        $snapshot = [];
        foreach (DB::select('SHOW TABLES') as $table) {
            $name = array_values((array) $table)[0];
            $rows = [];
            foreach (DB::table($name)->get() as $value) {
                $row = (array) $value;
                $identity = isset($primary[$name]) ? array_intersect_key($row, array_flip($primary[$name])) : $row;
                $key = FixtureManifest::digest($identity);
                while (isset($rows[$key])) {
                    $key .= '#';
                }
                $rows[$key] = $row;
            }
            ksort($rows, SORT_STRING);
            $snapshot[$name] = $rows;
        }
        ksort($snapshot, SORT_STRING);

        return $snapshot;
    }

    /** $actors maps exact bearer-token/device IDs to fixture actor IDs. */
    public static function compare(array $before, array $after, string $phase, array $fixture, array $actors, string $startedAt, string $finishedAt): array
    {
        if (! in_array($phase, ['application', 'recovery', 'verify'], true) || array_keys($before) !== array_keys($after)) {
            throw new RuntimeException('B12 mutation guard rejected a phase or table-set change.');
        }
        $counts = ['tables_checked' => count($before), 'allowed_insertions' => 0, 'allowed_updates' => 0, 'allowed_deletions' => 0];
        foreach ($before as $table => $rows) {
            foreach (array_unique([...array_keys($rows), ...array_keys($after[$table])]) as $key) {
                $old = $rows[$key] ?? null;
                $new = $after[$table][$key] ?? null;
                if ($old === $new) {
                    continue;
                }
                if ($phase === 'verify' || ! self::allowed($table, $old, $new, $phase, $before, $after, $fixture, $actors, $startedAt, $finishedAt)) {
                    throw new RuntimeException('B12 unexpected mutation in '.$table.'.');
                }
                $counts[$old === null ? 'allowed_insertions' : ($new === null ? 'allowed_deletions' : 'allowed_updates')]++;
            }
        }

        return $counts;
    }

    private static function allowed(string $table, ?array $old, ?array $new, string $phase, array $before, array $after, array $fixture, array $actors, string $start, string $end): bool
    {
        if ($phase === 'application') {
            if ($old === null || $new === null) {
                return false;
            }
            $identity = $table === 'personal_access_tokens' ? ($actors['tokens'][(string) ($old['id'] ?? '')] ?? null) : ($actors['devices'][(string) ($old['id'] ?? '')] ?? null);
            $owner = $table === 'personal_access_tokens' ? ($old['tokenable_id'] ?? null) : ($old['user_id'] ?? null);
            if (! in_array($table, ['personal_access_tokens', 'auth_devices'], true) || $identity === null || $identity !== $owner) {
                return false;
            }
            $fields = $table === 'personal_access_tokens' ? ['last_used_at', 'updated_at'] : ['last_seen_at', 'updated_at'];

            return self::only($old, $new, $fields) && self::usageTimes($old, $new, $fields, $start, $end);
        }
        $requests = $fixture['valuation']['request_ids'];
        $requestMap = self::byId($after['lot_valuation_requests'] ?? []);
        $runs = self::byId($after['lot_valuation_runs'] ?? []);
        $previousRuns = self::byId($before['lot_valuation_runs'] ?? []);
        if ($table === 'jobs') {
            if ($old === null || $new !== null) {
                return false;
            }
            $payload = self::json($old['payload'] ?? null);
            $command = $payload['data']['command'] ?? null;

            return ($payload['displayName'] ?? null) === RebuildLotValuation::class
                && ($payload['data']['commandName'] ?? null) === RebuildLotValuation::class && is_string($command)
                && count(array_filter($requests, fn (string $id): bool => str_contains($command, 's:36:"'.$id.'";'))) === 1;
        }
        if ($table === 'lot_valuation_requests') {
            return $old !== null && $new !== null && in_array($old['id'], $requests, true)
                && self::only($old, $new, ['status', 'attempts', 'lease_token', 'lease_until', 'next_attempt_at', 'last_error_code', 'completed_at', 'updated_at']);
        }
        if ($table === 'lot_valuation_runs') {
            $request = $new === null ? null : ($requestMap[$new['request_id']] ?? null);

            return $old === null && $new !== null && $request !== null && in_array($new['request_id'], $requests, true)
                && $new['lot_id'] === $request['lot_id'] && $new['cost_version_id'] === $request['cost_version_id'];
        }
        if ($table === 'lot_valuation_rows') {
            $run = $new === null ? null : ($runs[$new['run_id']] ?? null);

            return $old === null && $new !== null && $run !== null && ! isset($previousRuns[$run['id']]) && in_array($run['request_id'], $requests, true)
                && $new['lot_id'] === $run['lot_id'] && $new['unit_cost_snapshot'] === $run['unit_cost_snapshot'];
        }
        if ($table === 'lots') {
            if ($old === null || $new === null || ! self::only($old, $new, ['current_valuation_run_id', 'updated_at'])) {
                return false;
            }
            $run = $runs[$new['current_valuation_run_id'] ?? ''] ?? null;

            return $run !== null && ! isset($previousRuns[$run['id']]) && $old['current_valuation_run_id'] !== $new['current_valuation_run_id']
                && in_array($run['request_id'], $requests, true) && $run['lot_id'] === $new['id'] && $run['cost_version_id'] === $new['current_cost_version_id'];
        }
        $events = self::byId($after['notification_events'] ?? []);
        $inboxes = self::byId($after['notification_inbox'] ?? []);
        $actorIds = array_column($fixture['actors'], 'id');
        $knownEvents = $fixture['notifications']['event_ids'];
        if ($table === 'notification_events') {
            if ($new === null) {
                return false;
            }
            if ($old !== null) {
                return in_array($old['id'], $knownEvents, true)
                    && self::only($old, $new, ['status', 'lease_token', 'lease_until', 'available_at', 'updated_at']);
            }

            return self::dailyEvent($new, $fixture, $start, $end);
        }
        if ($table === 'notification_inbox') {
            $event = $new === null ? null : ($events[$new['event_id']] ?? null);

            return $old === null && $new !== null && $event !== null && self::eventAllowed($event, $fixture, $start, $end)
                && in_array($new['user_id'], $actorIds, true) && in_array($new['user_id'], self::json($event['recipient_ids']), true)
                && self::json($new['source_ref']) === self::json($event['source_ref']) && $new['category'] === $event['category'] && $new['read_at'] === null;
        }
        if ($table === 'notification_deliveries') {
            if ($new === null || $new['installation_id'] !== $fixture['crypto']['installation_id']) {
                return false;
            }
            $inbox = $inboxes[$new['inbox_id']] ?? null;
            $event = $inbox === null ? null : ($events[$inbox['event_id']] ?? null);
            if ($inbox === null || $event === null || ! self::eventAllowed($event, $fixture, $start, $end)) {
                return false;
            }
            if ($old !== null) {
                return self::only($old, $new, ['status', 'attempts', 'lease_token', 'lease_until', 'next_attempt_at', 'provider_message_id', 'error_code', 'updated_at'])
                    && $new['provider_message_id'] === null && $new['status'] !== 'PROVIDER_ACCEPTED';
            }
            $installation = self::byId($after['push_installations'] ?? [])[$new['installation_id']] ?? null;

            return $installation !== null && $installation['user_id'] === $inbox['user_id'] && (int) $new['binding_version'] === (int) $installation['binding_version']
                && $new['provider_message_id'] === null && $new['status'] !== 'PROVIDER_ACCEPTED';
        }
        if ($table === 'notification_cursors') {
            if ($new === null || ! in_array($new['user_id'], $actorIds, true) || ($old !== null && ! self::only($old, $new, ['last_sequence']))) {
                return false;
            }
            $maximum = 0;
            foreach ($inboxes as $inbox) {
                if ($inbox['user_id'] === $new['user_id']) {
                    $maximum = max($maximum, (int) $inbox['recipient_sequence']);
                }
            }

            return (int) $new['last_sequence'] === $maximum && ($old === null || (int) $new['last_sequence'] >= (int) $old['last_sequence']);
        }

        return false;
    }

    private static function dailyEvent(array $row, array $fixture, string $start, string $end): bool
    {
        $reference = self::json($row['source_ref'] ?? null);
        $recipients = self::json($row['recipient_ids'] ?? null);
        $sites = self::json($row['site_ids'] ?? null);
        $day = $reference['local_date'] ?? '';
        $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
        $days = [(new DateTimeImmutable($start))->setTimezone($timezone)->format('Y-m-d'), (new DateTimeImmutable($end))->setTimezone($timezone)->format('Y-m-d')];

        return $row['type'] === CostReminderSourceResolver::TYPE && $row['category'] === 'cost' && in_array($day, $days, true)
            && in_array($reference['id'] ?? null, array_column($fixture['actors'], 'id'), true) && ($reference['version'] ?? null) === 1
            && $recipients === [$reference['id']] && $sites !== [] && array_diff($sites, array_values($fixture['site_ids'])) === []
            && ($reference['site_ids'] ?? null) === $sites && $row['event_key'] === CostReminderSourceResolver::eventKey($reference['id'], $day);
    }

    private static function eventAllowed(array $event, array $fixture, string $start, string $end): bool
    {
        return in_array($event['id'], $fixture['notifications']['event_ids'], true) || self::dailyEvent($event, $fixture, $start, $end);
    }

    private static function only(array $old, array $new, array $fields): bool
    {
        return array_diff_key($old, array_flip($fields)) === array_diff_key($new, array_flip($fields));
    }

    private static function usageTimes(array $old, array $new, array $fields, string $start, string $end): bool
    {
        $lower = (new DateTimeImmutable($start))->getTimestamp() - 1;
        $upper = (new DateTimeImmutable($end))->getTimestamp() + 1;
        foreach ($fields as $field) {
            if (($old[$field] ?? null) === ($new[$field] ?? null)) {
                continue;
            }
            if (! is_string($new[$field] ?? null)) {
                return false;
            }
            $time = strtotime($new[$field].' UTC');
            if ($time === false || $time < $lower || $time > $upper || (is_string($old[$field] ?? null) && $time < strtotime($old[$field].' UTC'))) {
                return false;
            }
        }

        return true;
    }

    private static function byId(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['id']] = $row;
        }

        return $result;
    }

    private static function json(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : $value;

        return is_array($decoded) ? $decoded : [];
    }
}
