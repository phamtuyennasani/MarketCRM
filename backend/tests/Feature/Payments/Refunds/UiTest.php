<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Livewire\RefundPayouts\ConfirmationForm;
use App\Livewire\RefundPayouts\IntentForm;
use App\Livewire\ReturnFinancialResolutions\ReviewForm;
use App\Models\Permission;
use App\Models\RefundObligation;
use App\Models\RefundPayoutIntent;
use App\Models\Sale;
use App\Models\Site;
use App\Models\User;
use App\Modules\Payments\Refunds\Actions\CreatePayoutIntent;
use Livewire\Livewire;
use RuntimeException;

class UiTest extends RefundsApiTestCase
{
    public function test_all_current_read_and_command_pages_render_without_materializing_or_repeating_financial_writes(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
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
            '/crm/refund-obligations/'.$obligation->id.'/payout-intents/create', '/crm/refund-payouts/'.$intent->id,
            '/crm/refund-payouts/'.$intent->id.'/confirm', '/crm/refund-payouts/'.$intent->id.'/cancel'] as $url) {
            $before = $this->rowDigests();
            $this->get($url)->assertOk();
            $this->assertSame($before, $this->rowDigests());
        }
    }

    public function test_livewire_approval_then_persistent_intent_then_partial_confirmation_use_real_commands(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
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
        $intentForm = Livewire::test(IntentForm::class, ['obligation' => $obligation->id])
            ->set('form.amount', '100000')->set('form.delivery_reference', 'Người nhận đã xác minh tại quầy01.')
            ->call('review')->assertSet('preview.proposed_amount', '100000')->call('post')->assertSet('pending', false)
            ->assertSet('result.status', 'PENDING_CONFIRMATION')->assertSet('form.amount', '')->assertSee('Mở lần chi đã lưu');
        $intent = RefundPayoutIntent::query()->whereKey($intentForm->get('result.document_id'))->firstOrFail();
        Livewire::test(ConfirmationForm::class, ['intent' => $intent->id, 'decision' => 'confirm'])
            ->set('form.amount', '60000')->set('form.confirmed_delivered', true)->set('form.remainder_not_delivered', true)
            ->set('form.remainder_reason', 'Khách xác nhận phần40000 chưa giao; giữ phần còn phải hoàn.')
            ->call('review')->assertSet('preview.physical_confirmation.actual_amount', '60000')
            ->call('post')->assertSet('pending', false)->assertSet('result.amount', '60000');
        $this->assertSame(['60000', '65000', '0'], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->reserved_amount]);
    }

    public function test_stale_approval_keeps_factual_inputs_and_requires_explicit_fresh_review(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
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

    public function test_lost_committed_intent_response_is_resolved_by_original_key_after_write_revocation(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $result = $this->approveReturn($this->returnApprovalInput($resolution));
        $user = $this->refundActor(['payments.view', 'refund.pay', 'customers.view']);
        $this->actingAs($user)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(IntentForm::class, ['obligation' => $result['refund_obligation_id']])
            ->set('form.amount', '100000')->set('form.delivery_reference', 'Đối chiếu người nhận trước lần giao01.')->call('review');
        $key = $form->get('requestKey');
        $input = $form->get('confirmedInput');
        $real = app(CreatePayoutIntent::class);
        app()->instance(CreatePayoutIntent::class, new IntentResponseProbe($real, true));
        try {
            $form->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input);
            $intent = RefundPayoutIntent::query()->sole();
            $user->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'refund.pay')->sole()->id);
            $before = $this->rowDigests();
            $form->call('lookupResult')->assertSet('pending', false)->assertSet('result.document_id', $intent->id)
                ->assertSet('requestKey', $key)->assertSet('confirmedInput', [])->assertSet('preview', []);
            $this->assertSame($before, $this->rowDigests());
            $this->assertDatabaseCount('refund_payout_intents', 1);
        } finally {
            app()->instance(CreatePayoutIntent::class, $real);
        }
    }

    public function test_uncertain_unsent_intent_cannot_be_dropped_or_resubmitted_after_changing_site(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $result = $this->approveReturn($this->returnApprovalInput($resolution));
        $other = Site::factory()->create();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(IntentForm::class, ['obligation' => $result['refund_obligation_id']])
            ->set('form.amount', '100000')->set('form.delivery_reference', 'Căn cứ đối chiếu chưa gửi.')->call('review');
        $key = $form->get('requestKey');
        $input = $form->get('confirmedInput');
        $real = app(CreatePayoutIntent::class);
        app()->instance(CreatePayoutIntent::class, new IntentResponseProbe($real, false));
        try {
            $form->call('post')->assertSet('pending', true);
            session(['crm.site_id' => $other->id]);
            $before = $this->rowDigests();
            $form->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input);
            $this->assertSame($before, $this->rowDigests());
            $this->assertDatabaseCount('refund_payout_intents', 0);
            $form->call('cancelReview')->assertStatus(409);
        } finally {
            app()->instance(CreatePayoutIntent::class, $real);
        }
    }
}

/** Inject loss outside the real committed action; never wrap a business command in a fake outer transaction. */
final class IntentResponseProbe
{
    public function __construct(private CreatePayoutIntent $real, private bool $afterCommit) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $key, array $input): array
    {
        if ($this->afterCommit) {
            $this->real->handle($actor, $key, $input);
        }
        throw new RuntimeException($this->afterCommit ? 'Lost response after actual saved payout intent.' : 'Uncertain transport before payout intent send.');
    }
}
