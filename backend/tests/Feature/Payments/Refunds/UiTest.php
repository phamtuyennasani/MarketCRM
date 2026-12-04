<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Livewire\RefundPayouts\ConfirmationForm;
use App\Livewire\RefundPayouts\IntentForm;
use App\Livewire\ReturnFinancialResolutions\ReviewForm;
use App\Models\Permission;
use App\Models\RefundObligation;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\User;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;

class UiTest extends RefundsApiTestCase
{
    public function test_office_reads_and_approval_pages_render_while_field_payout_pages_are_forbidden_without_writes(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $this->actingAs($this->actor);
        foreach (['/crm/return-financial-resolutions', '/crm/return-financial-resolutions/'.$resolution->id,
            '/crm/return-financial-resolutions/'.$resolution->id.'/approve',
            '/crm/sale-returns/'.$resolution->source_id.'/financial-resolution/create'] as $url) {
            $before = $this->rowDigests();
            $this->get($url)->assertOk();
            $this->assertSame($before, $this->rowDigests());
        }
        $result = $this->approveReturn($this->returnApprovalInput($resolution));
        $obligation = RefundObligation::query()->whereKey($result['refund_obligation_id'])->firstOrFail();
        $intent = $this->createIntent($obligation);
        foreach (['/crm/refund-obligations', '/crm/refund-obligations/'.$obligation->id,
            '/crm/refund-payouts/'.$intent->id] as $url) {
            $before = $this->rowDigests();
            $this->get($url)->assertOk();
            $this->assertSame($before, $this->rowDigests());
        }
        foreach (['/crm/refund-obligations/'.$obligation->id.'/payout-intents/create',
            '/crm/refund-payouts/'.$intent->id.'/confirm', '/crm/refund-payouts/'.$intent->id.'/cancel'] as $url) {
            $before = $this->rowDigests();
            $this->get($url)->assertForbidden();
            $this->assertSame($before, $this->rowDigests());
        }
    }

    public function test_livewire_office_approval_creates_an_unpaid_obligation_and_cannot_create_or_confirm_a_payout(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $this->actingAs($this->actor);
        $form = Livewire::test(ReviewForm::class, ['resolution' => $resolution->id]);
        foreach ($this->returnApprovalInput($resolution) as $field => $value) {
            if (in_array($field, ['confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount',
                'confirmed_unpaid_amount', 'refund_amount', 'debt_cancel_amount', 'reason', 'evidence_note'], true)) {
                $form->set('form.'.$field, $value);
            }
        }
        $form->call('review')->assertHasNoErrors()->assertSet('preview.decision.refund_amount', '125000')
            ->assertSee($this->customer->name)->call('post')->assertSet('pending', false)->assertSet('result.status', 'APPROVED_PENDING_PAYOUT');
        $obligation = RefundObligation::query()->sole();
        $before = $this->rowDigests();
        Livewire::test(IntentForm::class, ['obligation' => $obligation->id])->assertForbidden();
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(['0', '125000', '0'], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->reserved_amount]);
        $intent = $this->createIntent($obligation);
        $before = $this->rowDigests();
        foreach (['confirm', 'cancel'] as $decision) {
            Livewire::test(ConfirmationForm::class, ['intent' => $intent->id, 'decision' => $decision])->assertForbidden();
        }
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(['0', '125000', '100000'], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->reserved_amount]);
    }

    public function test_stale_approval_keeps_factual_inputs_and_requires_explicit_fresh_review(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $this->actingAs($this->actor);
        $input = $this->returnApprovalInput($resolution);
        $form = Livewire::test(ReviewForm::class, ['resolution' => $resolution->id]);
        foreach (['confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount', 'confirmed_unpaid_amount',
            'refund_amount', 'debt_cancel_amount', 'reason', 'evidence_note'] as $field) {
            $form->set('form.'.$field, $input[$field]);
        }
        $form->call('review')->assertSet('preview.decision.refund_amount', '125000');
        $this->collect('10000', 'refund-ui-intervening-collection');
        $before = $this->rowDigests();
        $form->call('post')->assertSet('pending', false)->assertSet('preview', [])->assertSet('confirmedInput', [])
            ->assertSet('form.refund_amount', '125000');
        $this->assertSame($before, $this->rowDigests());
        $form->call('refreshSource')->call('review')->assertSet('preview.decision.refund_amount', '125000');
    }

    public function test_lost_committed_office_approval_response_is_resolved_by_original_key_after_write_revocation(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $user = $this->refundActor(['payments.view', 'refund.approve', 'customers.view', 'sales.view']);
        $this->actingAs($user);
        $form = $this->approvalForm($resolution)->call('review');
        $key = $form->get('requestKey');
        $input = $form->get('confirmedInput');
        $real = app(ApproveReturnResolution::class);
        app()->instance(ApproveReturnResolution::class, new ApprovalResponseProbe($real, true));
        try {
            $form->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input);
            $this->assertSame('APPROVED_PENDING_PAYOUT', $resolution->fresh()->status);
            $user->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'refund.approve')->sole()->id);
            $before = $this->rowDigests();
            $form->call('lookupResult')->assertSet('pending', false)->assertSet('result.document_id', $resolution->id)
                ->assertSet('requestKey', $key)->assertSet('confirmedInput', [])->assertSet('preview', []);
            $this->assertSame($before, $this->rowDigests());
            $this->assertDatabaseCount('refund_obligations', 1);
            $this->assertDatabaseCount('refund_payout_intents', 0);
        } finally {
            app()->instance(ApproveReturnResolution::class, $real);
        }
    }

    public function test_uncertain_unsent_office_approval_keeps_its_original_payload_during_read_only_lookup(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $this->actingAs($this->actor);
        $form = $this->approvalForm($resolution)->call('review');
        $key = $form->get('requestKey');
        $input = $form->get('confirmedInput');
        $real = app(ApproveReturnResolution::class);
        app()->instance(ApproveReturnResolution::class, new ApprovalResponseProbe($real, false));
        try {
            $form->call('post')->assertSet('pending', true);
            $before = $this->rowDigests();
            $form->call('lookupResult')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input);
            $this->assertSame($before, $this->rowDigests());
            $this->assertDatabaseCount('refund_obligations', 0);
            $form->call('cancelReview')->assertStatus(409);
        } finally {
            app()->instance(ApproveReturnResolution::class, $real);
        }
    }

    private function approvalForm(ReturnFinancialResolution $resolution): Testable
    {
        $form = Livewire::test(ReviewForm::class, ['resolution' => $resolution->id]);
        $input = $this->returnApprovalInput($resolution);
        foreach (['confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount', 'confirmed_unpaid_amount',
            'refund_amount', 'debt_cancel_amount', 'reason', 'evidence_note'] as $field) {
            $form->set('form.'.$field, $input[$field]);
        }

        return $form;
    }
}

/** Inject loss outside the real committed action; never wrap a business command in a fake outer transaction. */
final class ApprovalResponseProbe
{
    public function __construct(private ApproveReturnResolution $real, private bool $afterCommit) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $key, array $input): array
    {
        if ($this->afterCommit) {
            $this->real->handle($actor, $key, $input);
        }
        throw new RuntimeException($this->afterCommit ? 'Lost response after actual office approval.' : 'Uncertain transport before office approval send.');
    }
}
