<?php

declare(strict_types=1);

namespace Tests\Support\Legacy;

use App\Models\Shift;
use App\Models\User;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Payments\Refunds\Actions\ReturnResolutionPosting;
use App\Modules\Payments\Refunds\Notifications\RefundNotifications;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Modules\Payments\Refunds\Services\SaleReturnFinancialService;
use App\Support\Commands\CommandContext;
use App\Support\Database\TestDatabaseGuard;
use LogicException;

/** Imports an old manual-split checkpoint into an isolated test database, never a new public workflow. */
final class HistoricalManualSplitReturnFixture implements SaleReturnFinancialBridge
{
    public function __construct(private SaleReturnFinancialService $current, private ReturnFinancialState $state,
        private ReturnResolutionPosting $posting, private RefundNotifications $notifications)
    {
        if (! app()->runningUnitTests() || ! app()->environment('testing')) {
            throw new LogicException('Historical return fixtures require the test application.');
        }
        app(TestDatabaseGuard::class)->assertSafe();
    }

    public function prepare(User $actor, string $siteId, string $shiftId, string $saleId, string $kind,
        bool $lock = false, string $connection = 'mysql', ?int $expectedAccountVersion = null): ?array
    {
        return $this->current->prepare($actor, $siteId, $shiftId, $saleId, $kind, $lock, $connection, $expectedAccountVersion);
    }

    public function register(User $actor, Shift $shift, string $kind, string $sourceId, string $reason,
        CommandContext $command, ?string $recipientReference = null): ?array
    {
        if ($shift->operating_mode !== 'STOCK_AND_CASH') {
            return null;
        }
        $facts = $this->state->registrationWhilePosting($kind, $sourceId, $command);
        $resolution = $this->posting->register($actor, $facts, $reason, $command);
        $this->notifications->requested($resolution, $command);

        return ['financial_resolution_id' => $resolution->id];
    }

    public function authorizeResult(User $actor, array $result, CommandContext $command): void
    {
        $this->current->authorizeResult($actor, $result, $command);
    }
}
