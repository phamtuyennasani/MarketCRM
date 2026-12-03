<?php

declare(strict_types=1);

namespace Tests\Support\Backup;

use App\Models\Attachment;
use App\Models\Lot;
use App\Models\LotValuationRequest;
use App\Models\LotValuationRun;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\ReportExport;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Inventory\Services\LotCostSelector;
use App\Modules\Inventory\Services\LotValuationRequests;
use App\Modules\Notifications\Actions\RecoverNotificationOutbox;
use App\Modules\Notifications\Gateways\DisabledPushGateway;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\NotificationAccess;
use App\Modules\Sales\Actions\PostSale;
use App\Support\Commands\CanonicalPayload;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/** Runs only inside the explicitly allowlisted B12 restored application. */
final class ApplicationVerifier
{
    private array $checks = [];

    public function __construct(private array $context, private array $fixture, private ?FullFinancialProof $financial = null)
    {
        $this->expect(app(PushGateway::class) instanceof DisabledPushGateway);
    }

    public function run(): array
    {
        $phase = $this->context['phase'];
        $startedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
        $before = MutationGuard::capture();
        $actors = $this->actorContexts();
        if ($phase === 'recovery') {
            $this->requireApplicationProof($this->context['run_directory']);
            $this->check('BR10', fn (): array => $this->recoverNotifications());
            $this->check('BR11', fn (): array => $this->recovery());
            $this->check('BR12', fn (): array => $this->restart());
        } elseif ($phase === 'application') {
            $this->check('BR04', fn (): array => $this->attachments(true));
            $this->check('BR06', fn (): array => [...$this->inventory(), ...$this->frozen(), ...($this->financial?->read() ?? [])]);
            $this->check('BR07', fn (): array => $this->costs());
            $this->check('BR08', fn (): array => [...$this->replay(true), ...($this->financial?->replay(true) ?? [])]);
            $this->check('BR09', fn (): array => [...$this->csv(true), ...($this->financial?->csv(true) ?? [])]);
        } elseif ($phase === 'verify') {
            $prior = $this->context['prior_run_directory'] ?? $this->context['run_directory'];
            $this->requireApplicationProof($prior);
            $this->check('BR04', fn (): array => $this->attachments(false));
            $this->check('BR06', fn (): array => [...$this->inventory(), ...$this->frozen(), ...($this->financial?->read() ?? [])]);
            $this->check('BR07', fn (): array => $this->costs());
            $this->check('BR08', fn (): array => [...$this->replay(false), ...($this->financial?->replay(false) ?? [])]);
            $this->check('BR09', fn (): array => [...$this->csv(false), ...($this->financial?->csv(false) ?? [])]);
            $this->check('BR10', fn (): array => $this->stableNotifications());
            $this->check('BR11', fn (): array => $this->stableValuations());
            $this->check('BR12', function () use ($prior): array {
                $proof = self::json($prior.'/.recovery-pass.json');
                $this->expect(($proof['backup_id'] ?? null) === $this->context['backup_id'] && ($proof['processes'] ?? 0) >= 2);

                return ['prior_processes' => $proof['processes'], 'mutations' => 0];
            });
        } else {
            throw new RuntimeException('Unsupported B12 application verification phase.');
        }
        $guardId = $phase === 'recovery' ? 'BR11' : 'BR06';
        try {
            $after = MutationGuard::capture();
            $counts = MutationGuard::compare($before, $after, $phase, $this->fixture, $actors, $startedAt,
                (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'));
            if ($phase === 'recovery') {
                foreach (NotificationEvent::query()->whereNotIn('id', array_column($before['notification_events'], 'id'))->get() as $event) {
                    foreach ($event->recipient_ids as $recipientId) {
                        $this->expect(in_array($recipientId, array_column($this->fixture['actors'], 'id'), true)
                            && app(NotificationAccess::class)->canView(User::query()->findOrFail($recipientId), $event->type, $event->source_ref, $event->site_ids));
                    }
                }
                foreach (NotificationInbox::query()->get() as $inbox) {
                    $this->expect(in_array($inbox->user_id, array_column($this->fixture['actors'], 'id'), true)
                        && app(NotificationAccess::class)->inbox(User::query()->findOrFail($inbox->user_id), $inbox));
                }
            }
            foreach ($this->checks as &$check) {
                if ($check['id'] === $guardId) {
                    $check['counts'] += array_combine(array_map(fn (string $key): string => 'mutation_guard_'.$key, array_keys($counts)), array_values($counts));
                }
            }
            unset($check);
        } catch (Throwable $error) {
            file_put_contents($this->context['run_directory'].'/verifier-failure.private.log', 'mutation-guard '.$error::class.' '.$error->getMessage().PHP_EOL.$error->getTraceAsString().PHP_EOL, FILE_APPEND | LOCK_EX);
            foreach ($this->checks as &$check) {
                if ($check['id'] === $guardId) {
                    $check['status'] = 'FAIL';
                    $check['counts']['mutation_guard_errors'] = 1;
                }
            }
            unset($check);
        }
        if ($this->status() === 'PASS' && $phase === 'application') {
            $this->writeProof();
        } elseif ($this->status() === 'PASS' && $phase === 'recovery') {
            file_put_contents($this->context['run_directory'].'/.recovery-pass.json', json_encode(['backup_id' => $this->context['backup_id'], 'processes' => 4], JSON_THROW_ON_ERROR), LOCK_EX);
        }

        return ['status' => $this->status(), 'checks' => $this->checks, 'counts' => [
            'passed' => count(array_filter($this->checks, fn (array $row): bool => $row['status'] === 'PASS')),
            'failed' => count(array_filter($this->checks, fn (array $row): bool => $row['status'] === 'FAIL')),
        ]];
    }

    public function authorizeChildRecovery(): void
    {
        $this->expect($this->context['phase'] === 'recovery');
        $this->requireApplicationProof($this->context['run_directory']);
    }

    private function attachments(bool $http): array
    {
        $allowed = $denied = 0;
        foreach ($this->fixture['attachments'] as $expected) {
            $record = Attachment::query()->findOrFail($expected['id']);
            $this->expect($record->disk === 'local' && $record->path === $expected['path'] && $record->purpose === $expected['purpose'] && $record->size === $expected['size']);
            $path = $this->file($expected['path']);
            $this->expect(filesize($path) === $expected['size'] && hash_file('sha256', $path) === $expected['sha256']);
            if ($http) {
                $response = $this->http($expected['allowed_actor_id'], $expected['api_path']);
                $this->expect($response['status'] === 200 && hash('sha256', $response['body']) === $expected['sha256']);
                $allowed++;
                $this->expect(in_array($this->http($expected['denied_actor_id'], $expected['api_path'])['status'], [403, 404], true));
                $denied++;
            }
        }
        $documentReads = $documentDenied = 0;
        if ($http) {
            foreach ($this->fixture['documents'] as $document) {
                $this->expect($this->http($document['allowed_actor_id'], $document['api_path'])['status'] === 200);
                $documentReads++;
                $this->expect(in_array($this->http($document['denied_actor_id'], $document['api_path'])['status'], [403, 404], true));
                $documentDenied++;
            }
            foreach (['/storage/'.$this->fixture['attachments'][0]['path'], '/api/v1/attachments/..%2F..%2F.env'] as $path) {
                $this->expect(in_array($this->http($this->fixture['actors'][0]['id'], $path)['status'], [403, 404], true));
            }
        }

        return ['attachments' => count($this->fixture['attachments']), 'purposes' => count(array_unique(array_column($this->fixture['attachments'], 'purpose'))),
            'authorized_reads' => $allowed, 'denied_reads' => $denied, 'document_reads' => $documentReads, 'document_denied' => $documentDenied, 'http_requests' => $allowed + $denied + $documentReads + $documentDenied + ($http ? 2 : 0)];
    }

    private function inventory(): array
    {
        $this->expect(Artisan::call('crm:reconcile-inventory') === 0);
        $actual = DB::table('stock_balances as b')->join('stock_locations as l', 'l.id', '=', 'b.location_id')
            ->selectRaw('l.site_id,l.type,b.lot_id,b.`condition`,SUM(b.qty) qty')->groupBy('l.site_id', 'l.type', 'b.lot_id', 'b.condition')->get();
        $map = [];
        $total = BigDecimal::zero();
        foreach ($actual as $row) {
            $key = implode('|', [$row->site_id ?? '', $row->type, $row->lot_id, $row->condition]);
            $map[$key] = (string) BigDecimal::of($row->qty)->toScale(3);
            $total = $total->plus($row->qty);
        }
        foreach ($this->fixture['expected_inventory'] as $row) {
            $key = implode('|', [$row['site_id'] ?? '', $row['location_type'], $row['lot_id'], $row['condition']]);
            $this->expect(($map[$key] ?? '0.000') === $row['qty']);
            unset($map[$key]);
        }
        foreach ($map as $qty) {
            $this->expect($qty === '0.000');
        }
        $this->expect((string) $total->toScale(3) === ($this->financial?->inventoryTotal() ?? '58.350'));

        return ['reconcile_mismatches' => 0, 'expected_buckets' => count($this->fixture['expected_inventory']), 'actual_buckets' => count($actual)];
    }

    private function frozen(): array
    {
        foreach ($this->fixture['frozen'] as $source) {
            $row = DB::table($source['table'])->where('id', $source['id'])->first();
            $this->expect($row !== null && FixtureManifest::digest((array) $row) === $source['sha256']);
        }

        return ['unchanged_frozen_rows' => count($this->fixture['frozen'])];
    }

    private function replay(bool $execute): array
    {
        $replay = $this->fixture['replay'];
        $record = RequestResult::query()->where('operation', $replay['operation'])->where('request_key', $replay['request_key'])->sole();
        $this->expect($record->actor_user_id === $replay['actor_id'] && $record->result_reference === $replay['source_document_id']
            && app(CanonicalPayload::class)->hash($record->result_payload) === $replay['result_sha256']);
        if ($execute) {
            $before = $this->businessDigest();
            $input = json_decode(Crypt::decryptString($replay['input_encrypted']), true, flags: JSON_THROW_ON_ERROR);
            $result = app(PostSale::class)->handle(User::query()->findOrFail($replay['actor_id']), $replay['request_key'], $input);
            $this->expect(app(CanonicalPayload::class)->hash($result) === $replay['result_sha256'] && $this->businessDigest() === $before);
        }

        return ['source_documents' => 1, 'replayed' => $execute ? 1 : 0, 'new_stock_events' => 0];
    }

    private function costs(): array
    {
        $expected = $this->fixture['valuation'];
        app(ReadSnapshot::class)->run(function () use ($expected): void {
            $selector = app(LotCostSelector::class);
            $before = $selector->select([$expected['lot_id']], $expected['cost_markers']['before'])[$expected['lot_id']];
            $v1 = $selector->select([$expected['lot_id']], $expected['cost_markers']['v1'])[$expected['lot_id']];
            $v2 = $selector->select([$expected['lot_id']], $expected['cost_markers']['v2'])[$expected['lot_id']];
            $this->expect($before['unit_cost'] === null && $v1['unit_cost'] === '10000.0000' && $v2['unit_cost'] === '12000.0000'
                && $v2['cost_version_id'] === $expected['current_cost_version_id']);
        });
        $lot = Lot::query()->findOrFail($expected['lot_id']);
        $run = LotValuationRun::query()->findOrFail($lot->current_valuation_run_id);
        $this->expect($lot->current_cost_version_id === $expected['current_cost_version_id'] && $run->cost_version_id === $expected['current_cost_version_id']);
        $this->expect(Lot::query()->where('cost_status', 'PENDING')->exists()
            && Lot::query()->where('cost_status', 'KNOWN')->whereHas('currentCostVersion', fn ($query) => $query->where('unit_cost', '0'))->exists());

        return ['cost_as_of_markers' => 3, 'current_pointer_matches' => 1, 'missing_distinguished_from_zero' => 1];
    }

    private function csv(bool $regenerate): array
    {
        $expected = $this->fixture['export'];
        $record = ReportExport::query()->findOrFail($expected['id']);
        $digest = FixtureManifest::digest((array) DB::table('report_exports')->where('id', $record->id)->first());
        $this->expect($record->disk === 'local' && $record->storage_path === 'reports/'.$record->id.'.csv'
            && $record->size === $expected['size'] && $record->sha256 === $expected['sha256'] && hash('sha256', $record->csv_content) === $expected['sha256']);
        if ($regenerate) {
            // Only the derived cache of this exact fixture export is removed.
            Storage::disk('local')->delete($record->storage_path);
            $this->expect(! Storage::disk('local')->exists($record->storage_path));
            $this->expect(in_array($this->http($expected['denied_actor_id'], '/api/v1/report-exports/'.$record->id)['status'], [403, 404], true));
            $this->expect(! Storage::disk('local')->exists($record->storage_path));
            $response = $this->http($expected['owner_actor_id'], '/api/v1/report-exports/'.$record->id);
            $this->expect($response['status'] === 200 && hash('sha256', $response['body']) === $expected['sha256']);
        }
        $path = $this->file($record->storage_path);
        $this->expect(hash_file('sha256', $path) === $expected['sha256'] && filesize($path) === $expected['size']);
        $this->expect($digest === FixtureManifest::digest((array) DB::table('report_exports')->where('id', $record->id)->first()));

        return ['authoritative_csv' => 1, 'regenerated' => $regenerate ? 1 : 0, 'denied_downloads' => $regenerate ? 1 : 0, 'export_rows_changed' => 0];
    }

    private function recovery(): array
    {
        app(LotValuationRequests::class)->recover();
        $worker = $this->child('worker');
        $this->expect(($worker['status'] ?? null) === 'PASS');
        $before = $this->recoveryDigest();
        app(LotValuationRequests::class)->recover();
        $workerAgain = $this->child('worker');
        $this->expect(($workerAgain['status'] ?? null) === 'PASS' && $worker['pid'] !== $workerAgain['pid']);
        $this->expect($this->recoveryDigest() === $before);
        $stable = $this->stableValuations();
        file_put_contents($this->context['run_directory'].'/.worker-proof.json', json_encode(['backup_id' => $this->context['backup_id'], 'pids' => [$worker['pid'], $workerAgain['pid']]], JSON_THROW_ON_ERROR), LOCK_EX);

        return [...$stable, 'worker_processes' => 2, 'duplicates_added' => 0];
    }

    private function recoverNotifications(): array
    {
        $first = app(RecoverNotificationOutbox::class)->run();
        $this->expect($first['errors'] === 0);
        $drain = [];
        if ($this->financial !== null) {
            // Dispatch timestamps a new delivery after the recovery query's
            // cutoff. Let the next real pass process it before proving rest.
            $settled = false;
            $drainedEvents = 0;
            $drainedDeliveries = 0;
            for ($pass = 1; $pass <= 10; $pass++) {
                $before = $this->recoveryDigest();
                $result = app(RecoverNotificationOutbox::class)->run();
                $this->expect($result['errors'] === 0);
                $drainedEvents += $result['events'];
                $drainedDeliveries += $result['deliveries'];
                if ($result['events'] === 0 && $result['deliveries'] === 0 && $this->recoveryDigest() === $before) {
                    $settled = true;
                    break;
                }
            }
            $this->expect($settled);
            $drain = ['drain_passes' => $pass, 'drained_events' => $drainedEvents, 'drained_deliveries' => $drainedDeliveries];
        }
        $before = $this->recoveryDigest();
        $again = app(RecoverNotificationOutbox::class)->run();
        $this->expect($again['errors'] === 0 && $again['events'] === 0 && $this->recoveryDigest() === $before);
        if ($this->financial !== null) {
            $this->expect($again['deliveries'] === 0);
        }

        return [...$this->stableNotifications(), 'first_events' => $first['events'], 'second_events' => $again['events'], 'duplicates_added' => 0, ...$drain];
    }

    private function restart(): array
    {
        $proof = self::json($this->context['run_directory'].'/.worker-proof.json');
        $this->expect(($proof['backup_id'] ?? null) === $this->context['backup_id'] && count(array_unique($proof['pids'] ?? [])) === 2);
        $before = $this->recoveryDigest();
        $one = $this->child('scheduler');
        $two = $this->child('scheduler');
        // Scheduled reminders are idempotent; completed fixture work stays fixed.
        $this->expect(($one['status'] ?? null) === 'PASS' && ($two['status'] ?? null) === 'PASS' && $one['pid'] !== $two['pid']);
        $this->expect($this->recoveryDigest() === $before);
        $this->stableNotifications();
        $this->stableValuations();

        return ['worker_processes' => 2, 'scheduler_processes' => 2, 'real_commands_executed' => 4, 'duplicate_effects' => 0, 'external_push_calls' => 0];
    }

    private function stableNotifications(): array
    {
        $ids = $this->fixture['notifications']['event_ids'];
        $this->expect(NotificationEvent::query()->whereIn('id', $ids)->where('status', 'DISPATCHED')->count() === count($ids));
        $this->expect(NotificationInbox::query()->whereIn('event_id', $ids)->count() > 0);
        $this->expect(DB::table('notification_inbox')->select('event_id', 'user_id')->groupBy('event_id', 'user_id')->havingRaw('COUNT(*) > 1')->count() === 0);
        $deliveries = DB::table('notification_deliveries')->whereIn('inbox_id', DB::table('notification_inbox')->select('id')->whereIn('event_id', $ids));
        $this->expect((clone $deliveries)->count() > 0);
        $this->expect((clone $deliveries)->whereIn('status', ['PENDING', 'RETRY', 'SENDING', 'PROVIDER_ACCEPTED'])->count() === 0);

        return ['completed_events' => count($ids), 'deliveries' => $deliveries->count(), 'external_push_calls' => 0];
    }

    private function stableValuations(): array
    {
        $requests = $this->fixture['valuation']['request_ids'];
        $this->expect(LotValuationRequest::query()->whereIn('id', $requests)->where('status', 'COMPLETED')->count() === count($requests));
        $this->expect(LotValuationRun::query()->whereIn('request_id', $requests)->count() === count($requests));
        $checkedRows = 0;
        foreach (LotValuationRun::query()->whereIn('request_id', $requests)->get() as $run) {
            $movementIds = DB::table('stock_movements as m')->join('stock_events as e', 'e.id', '=', 'm.event_id')->where('m.lot_id', $run->lot_id)
                ->where('e.posted_at', '<=', $run->data_as_of)->orderBy('m.id')->pluck('m.id')->all();
            $rows = DB::table('lot_valuation_rows')->where('run_id', $run->id)->orderBy('movement_id')->get();
            $this->expect($movementIds !== [] && $rows->pluck('movement_id')->all() === $movementIds);
            $netQty = BigDecimal::zero();
            $netValue = BigDecimal::zero();
            foreach ($rows as $row) {
                $this->expect($row->lot_id === $run->lot_id && $row->unit_cost_snapshot === $run->unit_cost_snapshot
                    && (string) BigDecimal::of($row->qty_delta)->multipliedBy($run->unit_cost_snapshot)->toScale(7) === $row->exact_amount7);
                $netQty = $netQty->plus($row->qty_delta);
                $netValue = $netValue->plus($row->exact_amount7);
                $checkedRows++;
            }
            $expectedQty = $run->lot_id === $this->fixture['valuation']['lot_id'] ? '21.000' : '25.000';
            $this->expect((string) $netQty->toScale(3) === $expectedQty && $run->totals['system_stock_qty'] === $expectedQty
                && $run->totals['inventory_value_exact7'] === (string) $netValue->toScale(7));
        }
        $this->expect(DB::table('failed_jobs')->count() === 0);
        $this->expect(DB::table('jobs')->count() === 0);
        $this->costs();
        $this->frozen();
        $this->expect(Artisan::call('crm:reconcile-inventory') === 0);

        return ['completed_valuation_requests' => count($requests), 'runs' => count($requests), 'valuation_rows_verified' => $checkedRows, 'failed_jobs' => 0];
    }

    private function child(string $role): array
    {
        $script = dirname(__DIR__, 4).'/scripts/backup/verify-application.php';
        $process = new Process([PHP_BINARY, $script, '--context', $this->context['_context_file'], '--'.$role.'-once'], dirname(__DIR__, 3), timeout: 180);
        $process->run();
        file_put_contents($this->context['run_directory'].'/'.$role.'-'.bin2hex(random_bytes(4)).'.private.log', $process->getOutput().$process->getErrorOutput(), LOCK_EX);
        $this->expect($process->isSuccessful());

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function runChild(string $role): array
    {
        if ($role === 'worker') {
            $exit = Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--max-jobs' => 100, '--sleep' => 0, '--tries' => 1, '--timeout' => 60]);
        } elseif ($role === 'scheduler') {
            $events = app(Schedule::class)->events();
            foreach (['crm:recover-notifications', 'crm:recover-lot-valuations'] as $required) {
                if (count(array_filter($events, fn ($event): bool => str_contains($event->command ?? '', $required))) !== 1) {
                    throw new RuntimeException('B12 required recovery schedule missing.');
                }
            }
            $exit = Artisan::call('schedule:run');
        } else {
            throw new RuntimeException('Unsupported B12 child role.');
        }

        return ['status' => $exit === 0 ? 'PASS' : 'FAIL', 'pid' => getmypid(), 'commands' => 1];
    }

    private function recoveryDigest(): string
    {
        $tables = ['notification_inbox', 'notification_deliveries', 'notification_cursors', 'lot_valuation_requests', 'lot_valuation_runs', 'lot_valuation_rows', 'stock_events', 'stock_movements', 'stock_balances'];

        return $this->tablesDigest($tables);
    }

    private function businessDigest(): string
    {
        return $this->tablesDigest(['sales', 'sale_items', 'request_results', 'stock_events', 'stock_movements', 'stock_balances', 'audit_logs', 'notification_events']);
    }

    private function tablesDigest(array $tables): string
    {
        $digests = [];
        foreach ($tables as $table) {
            $query = DB::table($table);
            if ($table === 'notification_inbox') {
                $query->whereIn('event_id', $this->fixture['notifications']['event_ids']);
            } elseif ($table === 'notification_deliveries') {
                $query->whereIn('inbox_id', DB::table('notification_inbox')->select('id')->whereIn('event_id', $this->fixture['notifications']['event_ids']));
            } elseif ($table === 'notification_cursors') {
                // A new day's legitimate reminder advances the same recipient
                // cursor; uniqueness of fixture inbox IDs is checked separately.
                continue;
            } elseif ($table === 'lot_valuation_requests') {
                $query->whereIn('id', $this->fixture['valuation']['request_ids']);
            } elseif ($table === 'lot_valuation_runs') {
                $query->whereIn('request_id', $this->fixture['valuation']['request_ids']);
            } elseif ($table === 'lot_valuation_rows') {
                $query->whereIn('run_id', DB::table('lot_valuation_runs')->select('id')->whereIn('request_id', $this->fixture['valuation']['request_ids']));
            }
            $rows = array_map(fn ($row): string => FixtureManifest::digest((array) $row), $query->get()->all());
            sort($rows, SORT_STRING);
            $digests[$table] = $rows;
        }

        return hash('sha256', json_encode($digests, JSON_THROW_ON_ERROR));
    }

    private function file(string $relative): string
    {
        if (! FixtureManifest::relative($relative)) {
            throw new RuntimeException('B12 file path invalid.');
        }
        $root = realpath($this->context['target_private_storage_root']);
        $path = realpath(Storage::disk('local')->path($relative));
        $this->expect($root !== false && $path !== false && is_file($path) && ! is_link($path)
            && str_starts_with(strtolower($path), strtolower($root).DIRECTORY_SEPARATOR));

        return $path;
    }

    private function http(string $actorId, string $path): array
    {
        $actor = array_values(array_filter($this->fixture['actors'], fn (array $row): bool => $row['id'] === $actorId))[0] ?? null;
        $this->expect($actor !== null);
        $token = Crypt::decryptString($actor['token_encrypted']);
        app('auth')->forgetGuards();
        $request = Request::create($path, 'GET', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => parse_url(config('app.url'), PHP_URL_HOST)]);
        $kernel = app(Kernel::class);
        $response = $kernel->handle($request);
        try {
            return ['status' => $response->getStatusCode(), 'body' => ResponseBody::read($response)];
        } finally {
            $kernel->terminate($request, $response);
        }
    }

    private function actorContexts(): array
    {
        $tokens = $devices = [];
        foreach ($this->fixture['actors'] as $actor) {
            $token = PersonalAccessToken::findToken(Crypt::decryptString($actor['token_encrypted']));
            $this->expect($token !== null && $token->tokenable_id === $actor['id'] && $token->tokenable_type === User::class);
            $device = DB::table('auth_devices')->where('user_id', $actor['id'])->where('token_id', $token->id)->sole();
            $tokens[(string) $token->id] = $actor['id'];
            $devices[$device->id] = $actor['id'];
        }

        return ['tokens' => $tokens, 'devices' => $devices];
    }

    private function check(string $id, callable $callback): void
    {
        try {
            $this->checks[] = ['id' => $id, 'status' => 'PASS', 'counts' => $callback()];
        } catch (Throwable $error) {
            file_put_contents($this->context['run_directory'].'/verifier-failure.private.log', $id.' '.$error::class.' '.$error->getMessage().PHP_EOL.$error->getTraceAsString().PHP_EOL, FILE_APPEND | LOCK_EX);
            $this->checks[] = ['id' => $id, 'status' => 'FAIL', 'counts' => ['errors' => 1]];
        }
    }

    private function status(): string
    {
        return count(array_filter($this->checks, fn (array $row): bool => $row['status'] !== 'PASS')) === 0 ? 'PASS' : 'FAIL';
    }

    private function expect(bool $condition): void
    {
        if (! $condition) {
            throw new RuntimeException('B12 application proof did not match the fixture.');
        }
    }

    private function writeProof(): void
    {
        file_put_contents($this->context['run_directory'].'/.application-pass.json', json_encode(['backup_id' => $this->context['backup_id'],
            'fixture_sha256' => hash_file('sha256', $this->context['fixture_manifest']), 'checks' => array_column($this->checks, 'id')], JSON_THROW_ON_ERROR), LOCK_EX);
    }

    private function requireApplicationProof(string $directory): void
    {
        $proof = self::json($directory.'/.application-pass.json');
        $this->expect(($proof['backup_id'] ?? null) === $this->context['backup_id']
            && ($proof['fixture_sha256'] ?? null) === hash_file('sha256', $this->context['fixture_manifest'])
            && ($proof['checks'] ?? null) === ['BR04', 'BR06', 'BR07', 'BR08', 'BR09']);
    }

    public static function json(string $file): array
    {
        if (! is_file($file) || is_link($file)) {
            throw new RuntimeException('B12 proof file missing or invalid.');
        }
        $value = json_decode(file_get_contents($file), true, 128, JSON_THROW_ON_ERROR);
        if (! is_array($value)) {
            throw new RuntimeException('B12 proof JSON invalid.');
        }

        return $value;
    }
}
