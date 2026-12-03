<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\Permission;
use App\Models\RefundObligation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Site;
use App\Models\User;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;

final class PermissionsAndHistoryTest extends RefundsCommandTestCase
{
    /** @param list<string> $permissions
     * @return array{User,Role}
     */
    private function userWith(array $permissions, ?Site $site = null): array
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $user->roles()->attach($role);
        $user->sites()->attach($site ?? $this->site);

        return [$user, $role];
    }

    public function test_only_the_actual_intent_cashier_can_post_and_later_history_rechecks_current_read_rights(): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveReturn(Sale::query()->findOrFail($this->checkout()['document_id']));
        $approved = $this->approveReturn($this->returnApprovalInput($resolution));
        [$owner, $ownerRole] = $this->userWith(['payments.view', 'refund.pay']);
        [$other] = $this->userWith(['payments.view', 'refund.pay', 'refund.approve']);
        $this->actor = $owner;
        $intent = $this->createIntent(RefundObligation::query()->findOrFail($approved['refund_obligation_id']));
        $input = $this->confirmationInput($intent);
        $before = $this->rowDigests();
        try {
            app(PostRefundPayout::class)->handle($other, 'wrong-cashier-post', $input);
            $this->fail('Approving permission does not authorize another cashier to report delivery.');
        } catch (DomainError $error) {
            $this->assertSame('REFUND_CASHIER_MISMATCH', $error->errorCode);
            $this->assertSame(403, $error->httpStatus);
        }
        $this->assertSame($before, $this->rowDigests());
        $result = app(PostRefundPayout::class)->handle($owner, 'owner-post', $input);
        $ownerRole->permissions()->detach(Permission::query()->where('code', 'refund.pay')->sole()->id);
        config(['payments.enabled' => false]);
        $after = $this->rowDigests();
        $this->assertRefundResult($result, app(PostRefundPayout::class)->handle($owner, 'owner-post', $input));
        $lookup = app(RequestResultLookup::class)->handle($owner, ['site_id' => $this->site->id,
            'operation' => RefundCommandResult::POST, 'request_key' => 'owner-post']);
        $this->assertRefundResult([...$result, 'request_key' => 'owner-post'], $lookup);
        $this->assertSame($after, $this->rowDigests());
        $ownerRole->permissions()->detach(Permission::query()->where('code', 'payments.view')->sole()->id);
        $revoked = $this->rowDigests();
        try {
            app(PostRefundPayout::class)->handle($owner, 'owner-post', $input);
            $this->fail('Historical replay must check current read permission.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($revoked, $this->rowDigests());
    }

    public function test_receiving_staff_cannot_approve_or_pay_and_other_site_assignment_never_authorizes_the_source(): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveReturn(Sale::query()->findOrFail($this->checkout()['document_id']));
        [$receiver] = $this->userWith(['payments.view', 'sales.view', 'customers.view', 'sale-returns.receive']);
        [$outsider] = $this->userWith(['payments.view', 'sales.view', 'customers.view', 'refund.approve'], Site::factory()->create());
        $input = $this->returnApprovalInput($resolution);
        $before = $this->rowDigests();
        foreach ([$receiver, $outsider] as $actor) {
            try {
                app(PreviewReturnResolution::class)->handle($actor, $input);
                $this->fail('Approval requires current permission at the source site.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($before, $this->rowDigests());
        $approved = $this->approveReturn($input);
        $obligation = RefundObligation::query()->findOrFail($approved['refund_obligation_id']);
        $before = $this->rowDigests();
        try {
            app(PreviewRefundPayoutIntent::class)->handle($receiver, $this->payoutIntentInput($obligation));
            $this->fail('Receiving stock does not grant payment permission.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($before, $this->rowDigests());
    }
}
