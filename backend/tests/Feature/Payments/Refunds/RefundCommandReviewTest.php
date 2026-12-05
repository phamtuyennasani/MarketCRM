<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\Permission;
use App\Models\RefundObligation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Modules\Payments\Refunds\Actions\CancelPayoutIntent;
use Illuminate\Auth\Access\AuthorizationException;

/** Manual-approval cases import historical LEGACY_MANUAL_SPLIT checkpoints; new returns use DEBT_FIRST. */
final class RefundCommandReviewTest extends RefundsCommandTestCase
{
    public function test_new_key_admin_cancel_retry_requires_current_approve_while_same_key_history_requires_read_only(): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->findOrFail($this->checkout()['document_id']));
        $this->approveReturn($this->returnApprovalInput($resolution));
        $intent = $this->createIntent(RefundObligation::query()->sole());
        $canceller = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', ['payments.view', 'refund.pay', 'refund.approve'])->pluck('id'));
        $canceller->roles()->attach($role);
        $canceller->sites()->attach($this->site);
        $input = ['schema' => 1, 'payout_intent_id' => $intent->id, 'expected_version' => 1,
            'confirmed_not_delivered' => true, 'reason' => 'Quản lý xác minh chủ phiếu chưa giao tiền.'];
        $result = app(CancelPayoutIntent::class)->handle($canceller, 'review-admin-cancel', $input);
        $role->permissions()->detach(Permission::query()->where('code', 'refund.approve')->sole()->id);
        $before = $this->rowDigests();
        $this->assertRefundResult($result, app(CancelPayoutIntent::class)->handle($canceller, 'review-admin-cancel', $input));
        $this->assertSame($before, $this->rowDigests());
        try {
            app(CancelPayoutIntent::class)->handle($canceller, 'review-admin-cancel-new-key', $input);
            $this->fail('A non-owner with refund.pay alone cannot make a new cancellation command.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($before, $this->rowDigests());
    }
}
