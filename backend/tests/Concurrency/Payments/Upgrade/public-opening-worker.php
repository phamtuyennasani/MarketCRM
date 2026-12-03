<?php

declare(strict_types=1);

use App\Models\CashSession;
use App\Models\Permission;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Shifts\CalendarLocks;
use App\Modules\Shifts\ShiftCommands;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\Concurrency\WorkerContext;
use Tests\Unit\Shared\FrozenClock;

require dirname(__DIR__, 4).'/vendor/autoload.php';

try {
    $body = file_get_contents($argv[1]);
    if ($body === false) {
        throw new RuntimeException('Cannot read the private public-opening configuration.');
    }
    $configuration = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    $scenario = $configuration['scenario'];
    if (! in_array($role, ['a', 'b'], true) || ! in_array($scenario, ['open_open', 'same_key', 'open_fund', 'revoke_open', 'revoke_cash', 'disable_site'], true)) {
        throw new RuntimeException('Invalid public opening scenario.');
    }
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'database.connections.mysql_report' => $configuration['report_connection'], 'payments.enabled' => true,
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    DB::purge('mysql_report');
    app(TestDatabaseGuard::class)->assertSafe();
    if (config('crm.schema_profile') !== 'full') {
        throw new RuntimeException('Public opening worker requires a full profile before bootstrap.');
    }
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($configuration['clock_now'])));
    $parameters = $configuration['parameters'];
    $worker = new WorkerContext(dirname($argv[1]), $role, 'b19-public-opening', $parameters);
    $actor = User::query()->whereKey($parameters['actor_id'])->firstOrFail();
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $worker->signal('connection_'.$role, $connectionId);
    $observed = false;
    $kind = null;
    $hold = function (array $metadata = []) use ($worker, &$observed, &$kind): void {
        $worker->signal('winner_ready', $metadata);
        $competitor = (int) $worker->waitFor('competitor_connection', 30);
        $deadline = microtime(true) + 20;
        do {
            foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                $sql = strtolower($process->Info ?? '');
                if ((int) $process->Id !== $competitor || (int) $process->Time < 1) {
                    continue;
                }
                if (str_starts_with($sql, 'insert into `request_results`')) {
                    $observed = true;
                    $kind = 'REQUEST_CLAIM_WAIT_UNDER_SITE_LOCK';
                } elseif (str_contains($sql, 'for update') && (str_contains($sql, '`calendar_locks`') || str_contains($sql, '`sites`'))) {
                    $observed = true;
                    $kind = 'CALENDAR_OR_SITE_FOR_UPDATE';
                }
                if ($observed) {
                    $worker->record('mysql_contention_observed', ['connection_id' => $competitor, 'state' => $process->State ?? '', 'kind' => $kind]);

                    return;
                }
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('The competing public command never reached an observable MySQL wait.');
    };
    $ready = [];
    if ($role === 'a' && $scenario === 'open_fund') {
        Event::listen('eloquent.created: '.CashSession::class, fn (CashSession $session) => $hold(['site_id' => $session->site_id,
            'shift_id' => $session->shift_id, 'cash_session_id' => $session->id, 'version' => 1]));
    } elseif ($role === 'a' && in_array($scenario, ['open_open', 'same_key'], true)) {
        $watch = true;
        DB::listen(function (QueryExecuted $query) use (&$watch, $hold): void {
            if ($watch && str_contains($query->sql, '`sites`') && str_contains(strtolower($query->sql), 'for update')) {
                $watch = false;
                $hold();
            }
        });
    } elseif ($role === 'b') {
        $ready = $worker->waitFor('winner_ready', 30);
        $worker->signal('competitor_connection', $connectionId);
    }
    try {
        if ($role === 'a' && in_array($scenario, ['revoke_open', 'revoke_cash', 'disable_site'], true)) {
            $result = DB::transaction(function () use ($actor, $scenario, $parameters, $hold): array {
                app(CalendarLocks::class)->acquire([$parameters['site_id']]);
                $hold();
                if ($scenario === 'disable_site') {
                    $setting = SitePaymentSetting::query()->whereKey($parameters['site_id'])->lockForUpdate()->firstOrFail();
                    $setting->fill(['enabled' => false, 'activation_epoch_id' => null, 'activated_by' => null,
                        'activated_at' => null, 'version' => $setting->version + 1])->save();
                } else {
                    $permission = Permission::query()->where('code', $scenario === 'revoke_open' ? 'shifts.open' : 'cash.view')->sole();
                    $actor->roles()->sole()->permissions()->detach($permission);
                }

                return ['changed' => $scenario];
            });
        } elseif ($scenario === 'open_fund' && $role === 'b') {
            $result = app(FundCashSession::class)->handle($actor, 'b19-race-'.$scenario.'-'.$role, [...$ready, 'cash_source_id' => $parameters['source_id']]);
        } else {
            $key = $scenario === 'same_key' ? 'b19-race-same-key' : 'b19-race-'.$scenario.'-'.$role;
            $result = app(ShiftCommands::class)->open($actor, $key, ['site_id' => $parameters['site_id'], 'business_period_id' => $parameters['period_id'],
                'opening' => ['opening_amount' => $parameters['opening_amount'], 'cash_source_ids' => [$parameters['source_id']]]]);
        }
        $outcome = ['result' => $result];
    } catch (DomainError $error) {
        $outcome = ['error_code' => $error->errorCode, 'http_status' => $error->httpStatus];
    } catch (AuthorizationException) {
        $outcome = ['error_code' => 'AUTHORIZATION_DENIED', 'http_status' => 403];
    }
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome, 'process_id' => getmypid(),
        'connection_id' => $connectionId, 'contention_observed' => $observed, 'contention_kind' => $kind,
        'transaction_level' => DB::transactionLevel(), 'report_transaction_level' => DB::connection('mysql_report')->transactionLevel(),
        'foreign_key_checks' => (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS value')->value,
        'worker_sha256' => hash_file('sha256', __FILE__)], JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    if (isset($worker)) {
        file_put_contents($worker->directory.'/'.$worker->role.'.private-error.log', $error::class.': '.$error->getMessage());
    }
    fwrite(STDERR, 'Public opening worker failed.'.PHP_EOL);
    exit(1);
}
