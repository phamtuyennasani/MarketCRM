<?php

namespace Tests\Feature\Core\Identity;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\AuditLog;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Identity\AccountAccessRevoker;
use App\Modules\Identity\Events\AccountAccessRevoked;
use App\Modules\Identity\Events\DeviceRevoked;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PDOException;
use RuntimeException;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;

class IdentityTransactionTest extends TestCase
{
    // Test real transaction ownership without a RefreshDatabase outer transaction.
    use AuthenticatesApiDevice;
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    public function test_revocation_joins_command_transaction_and_deadlock_retries_all_earlier_writes(): void
    {
        $actor = User::factory()->create();
        $user = User::factory()->create();
        $first = $this->authenticateApiDevice($user);
        $second = $this->authenticateApiDevice($user);
        $this->webSession($user);
        $attempts = 0;
        $levels = [];
        User::updating(function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
        });
        Event::listen(DeviceRevoked::class, function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
        });
        Event::listen(AccountAccessRevoked::class, function () use (&$attempts, &$levels): void {
            $levels[] = DB::transactionLevel();
            if ($attempts === 1) {
                $pdo = new PDOException('Deadlock found when trying to get lock; try restarting transaction', 40001);
                $pdo->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];
                throw new QueryException('mysql', 'injected revocation deadlock', [], $pdo);
            }
        });
        $context = new CommandContext($actor->id, 'identity.retry.test', 'identity-revocation-deadlock');
        $result = app(CommandRunner::class)->run($context, [], function () use ($actor, $user, &$attempts): array {
            $attempts++;
            DB::table('users')->where('id', $actor->id)->increment('version');
            User::query()->findOrFail($user->id)->forceFill(['is_active' => false])->save();

            return ['document_id' => $user->id];
        }, fn () => null);

        $this->assertSame(['document_id' => $user->id], $result);
        $this->assertSame(2, $attempts);
        $this->assertSame(2, $actor->fresh()->version, 'The first increment must roll back before retry.');
        $this->assertFalse($user->fresh()->is_active);
        foreach ([$first, $second] as $device) {
            $this->assertNotNull($device->fresh()->revoked_at);
            $this->assertNull($device->fresh()->token_id);
        }
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertNotEmpty($levels);
        $this->assertSame([1], array_values(array_unique($levels)));
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(1, RequestResult::count());
        $this->assertSame(1, AuditLog::count());
    }

    public function test_listener_failure_rolls_back_fortify_password_change_and_every_revocation_without_outer_transaction(): void
    {
        $user = User::factory()->create();
        $device = $this->authenticateApiDevice($user);
        $tokenId = $device->token_id;
        $sessionId = $this->webSession($user);
        $levels = [];
        Event::listen(AccountAccessRevoked::class, function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
            throw new RuntimeException('Injected revocation failure');
        });
        $this->assertSame(0, DB::transactionLevel());
        try {
            app(ResetUserPassword::class)->reset($user, ['password' => 'New-password-12345', 'password_confirmation' => 'New-password-12345']);
            $this->fail('Expected injected failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected revocation failure', $exception->getMessage());
        }
        $this->assertSame([1], $levels);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertNull($device->fresh()->revoked_at);
        $this->assertSame($tokenId, $device->fresh()->token_id);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenId]);
        $this->assertDatabaseHas('sessions', ['id' => $sessionId]);
    }

    public function test_standalone_device_revocation_owns_one_atomic_transaction(): void
    {
        $user = User::factory()->create();
        $device = $this->authenticateApiDevice($user);
        $tokenId = $device->token_id;
        $levels = [];
        Event::listen(DeviceRevoked::class, function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
            throw new RuntimeException('Injected device failure');
        });
        $this->assertSame(0, DB::transactionLevel());
        try {
            app(AccountAccessRevoker::class)->device($device);
            $this->fail('Expected injected failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected device failure', $exception->getMessage());
        }
        $this->assertSame([1], $levels);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertNull($device->fresh()->revoked_at);
        $this->assertSame($tokenId, $device->fresh()->token_id);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenId]);
    }

    private function webSession(User $user): string
    {
        $id = (string) Str::uuid();
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => base64_encode(serialize([])), 'last_activity' => time()]);

        return $id;
    }
}
