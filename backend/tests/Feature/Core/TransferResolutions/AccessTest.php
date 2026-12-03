<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Models\StockEvent;
use App\Models\TransferResolution;
use App\Modules\Transfers\Actions\CloseTransferReturnRemainder;
use App\Modules\Transfers\Actions\ConfirmTransferReturnRemainder;
use App\Modules\Transfers\Actions\CreateTransferReturn;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;

class AccessTest extends TransferResolutionTestCase
{
    public function test_source_and_destination_permissions_cannot_be_used_as_the_other_endpoint(): void
    {
        $transfer = $this->returnFixture();
        $source = $this->endpointActor($this->site);
        $destination = $this->endpointActor($this->destination);
        $this->forbidden(fn () => app(CreateTransferReturn::class)->handle($source, $transfer->id, 'source-cannot-send-return', $this->returnInput($transfer)));
        $this->assertSame(0, TransferResolution::count());

        $resolution = $this->reserveReturn($transfer);
        $events = StockEvent::count();
        $this->forbidden(fn () => app(ReceiveTransferReturn::class)->handle($destination, $transfer->id, $resolution['resolution_id'],
            'destination-cannot-receive-return', $this->returnReceiptInput($transfer, $resolution)));
        $this->forbidden(fn () => app(ConfirmTransferReturnRemainder::class)->handle($destination, $transfer->id, $resolution['resolution_id'],
            'destination-cannot-confirm-source', $this->confirmationInput($transfer, $resolution)));
        $confirmation = app(ConfirmTransferReturnRemainder::class)->handle($source, $transfer->id, $resolution['resolution_id'],
            'source-confirm-for-scope', $this->confirmationInput($transfer, $resolution));
        $this->forbidden(fn () => app(CloseTransferReturnRemainder::class)->handle($source, $transfer->id, $resolution['resolution_id'],
            'source-cannot-close-destination', $this->closeRemainderInput($transfer, $resolution, $confirmation['confirmation_id'])));
        $this->assertDatabaseCount('transfer_return_receipts', 0);
        $this->assertDatabaseCount('transfer_return_closures', 0);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
        $this->assertSame('0.000', $this->siteQty($this->site));
    }

    public function test_remainder_confirmation_does_not_change_versions_and_becomes_stale_when_source_authority_is_revoked(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $source = $this->endpointActor($this->site, ['transfers.view', 'transfers.reconcile']);
        $beforeState = $this->transferState($transfer);
        $confirmation = app(ConfirmTransferReturnRemainder::class)->handle($source, $transfer->id, $resolution['resolution_id'],
            'source-confirm-before-revoke', $this->confirmationInput($transfer, $resolution));
        $this->assertNotEmpty($confirmation['confirmation_id']);
        $this->assertSame($resolution['version'], $transfer->fresh()->version);
        $this->assertDatabaseHas('transfer_resolutions', ['id' => $resolution['resolution_id'], 'version' => $resolution['resolution_version']]);
        $this->assertSame($beforeState['source_fingerprint'], $this->transferState($transfer)['source_fingerprint']);
        $source->sites()->detach($this->site);
        $events = StockEvent::count();

        $this->domain('TRANSFER_RETURN_CONFIRMATION_STALE', fn () => app(CloseTransferReturnRemainder::class)->handle($this->actor, $transfer->id,
            $resolution['resolution_id'], 'close-after-source-revoke', $this->closeRemainderInput($transfer, $resolution, $confirmation['confirmation_id'])));
        $this->assertDatabaseCount('transfer_return_closures', 0);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
    }
}
