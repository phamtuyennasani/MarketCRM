<?php

namespace Tests\Feature\Core\Transfers;

use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\Transfer;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Transfers\Actions\CreateTransfer;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewDispatch;
use App\Modules\Transfers\Actions\PreviewTransferReceipt;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Modules\Transfers\Services\TransferLineState;
use App\Support\Commands\CanonicalPayload;
use Tests\Feature\Core\StockCounts\StockCountTestCase;
use Tests\Support\UsesCommittedTransferDatabase;

abstract class TransferTestCase extends StockCountTestCase
{
    use UsesCommittedTransferDatabase;

    protected Site $destination;

    protected string $destinationShift;

    /** @param list<string> $quantities */
    protected function transferStock(array $quantities = ['20']): void
    {
        $this->stock($quantities);
        $this->destination = Site::factory()->create();
        $this->actor->sites()->attach($this->destination);
        $draft = app(SaveOpeningBalance::class)->handle($this->actor, 'transfer-destination-opening-save', [
            'site_id' => $this->destination->id, 'code' => 'TRANSFER-DESTINATION-OPENING', 'opening_at' => '2026-12-01T16:00:00Z',
            'count_confirmed' => true, 'counted_total_qty' => '0', 'lines' => [],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'transfer-destination-opening-post', ['opening_balance_id' => $draft['document_id'], 'version' => 1]);
        $this->destinationShift = app(OpenShift::class)->handle($this->actor, 'transfer-destination-shift', ['site_id' => $this->destination->id,
            'business_period_id' => Shift::query()->findOrFail($this->shift)->business_period_id])['document_id'];
    }

    protected function createTransfer(string $qty = '20', int $lot = 0, string $key = 'transfer-create'): Transfer
    {
        $result = app(CreateTransfer::class)->handle($this->actor, $key, ['source_site_id' => $this->site->id,
            'destination_site_id' => $this->destination->id, 'lines' => [['lot_id' => $this->lots[$lot]->id, 'qty' => $qty]]]);

        return Transfer::query()->findOrFail($result['document_id']);
    }

    /** @return array<string, mixed> */
    protected function confirmedDispatch(Transfer $transfer): array
    {
        $input = ['version' => $transfer->version, 'expected_shift_id' => $this->shift];

        return [...$input, 'preview_token' => app(PreviewDispatch::class)->handle($this->actor, $transfer->id, $input)['preview_token']];
    }

    /** @return array<string, mixed> */
    protected function dispatchTransfer(Transfer $transfer, string $key = 'transfer-dispatch'): array
    {
        $result = app(DispatchTransfer::class)->handle($this->actor, $transfer->id, $key, $this->confirmedDispatch($transfer));
        $transfer->refresh();

        return $result;
    }

    /** @return array<string, mixed> */
    protected function receiptInput(Transfer $transfer, string $qty = '20', string $ref = 'weigh-1', string $condition = 'SELLABLE'): array
    {
        return ['version' => $transfer->version, 'expected_shift_id' => $this->destinationShift, 'receipt_ref' => $ref,
            'inspection_completed' => false, 'lines' => [['transfer_line_id' => $transfer->lines()->orderBy('line_no')->firstOrFail()->id,
                'declared_qty' => $qty, 'allocations' => [['condition' => $condition, 'qty' => $qty]]]]];
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    protected function confirmedReceipt(Transfer $transfer, array $input): array
    {
        return [...$input, 'preview_token' => app(PreviewTransferReceipt::class)->handle($this->actor, $transfer->id, $input)['preview_token']];
    }

    /** @param array<string, mixed>|null $input
     * @return array<string, mixed>
     */
    protected function receiveTransfer(Transfer $transfer, ?array $input = null, string $key = 'transfer-receive'): array
    {
        $result = app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, $key,
            $this->confirmedReceipt($transfer, $input ?? $this->receiptInput($transfer)));
        $transfer->refresh();

        return $result;
    }

    protected function siteQty(Site $site, string $condition = 'SELLABLE', int $lot = 0): string
    {
        return StockBalance::query()->join('stock_locations', 'stock_locations.id', '=', 'stock_balances.location_id')
            ->where('stock_locations.type', 'SITE')->where('stock_locations.site_id', $site->id)
            ->where('stock_balances.lot_id', $this->lots[$lot]->id)->where('condition', $condition)->value('qty') ?? '0.000';
    }

    /** @return array<string, mixed> */
    protected function transferState(Transfer $transfer): array
    {
        return app(TransferLineState::class)->read($transfer->fresh());
    }

    /** @param array<string, mixed> $expected
     * @param  array<string, mixed>  $actual
     */
    protected function assertSameResult(array $expected, array $actual): void
    {
        $canonical = app(CanonicalPayload::class);
        $this->assertSame($canonical->normalize($expected), $canonical->normalize($actual));
    }
}
