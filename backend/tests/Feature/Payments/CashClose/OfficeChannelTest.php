<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Livewire\CashCounts\Form as CountForm;
use App\Livewire\CashHandovers\LineForm;
use App\Livewire\CashSessions\Show as CashSessionShow;
use App\Livewire\CashSessions\Sources;
use App\Models\CashCount;
use App\Support\Crm\OfficeChannel;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\Checksum;

final class OfficeChannelTest extends CashCloseApiTestCase
{
    public function test_field_financial_forms_are_forbidden_before_resource_lookup_even_for_a_manager(): void
    {
        $this->actingAs($this->actor);
        $id = (string) Str::uuid();
        $before = $this->rowDigests();
        foreach (['/crm/debt-collections/create', '/crm/cash-counts/'.$id.'/save', '/crm/cash-counts/'.$id.'/submit',
            '/crm/cash-counts/'.$id.'/close', '/crm/cash-counts/'.$id.'/handover/create',
            '/crm/cash-handovers/'.$id.'/save', '/crm/cash-handovers/'.$id.'/send',
            '/crm/cash-handover-lines/'.$id.'/release', '/crm/cash-handover-lines/'.$id.'/receive',
            '/crm/cash-handover-lines/'.$id.'/dispute', '/crm/cash-sessions/'.$id.'/fund-movements/create',
            '/crm/refund-obligations/'.$id.'/payout-intents/create', '/crm/refund-payouts/'.$id.'/confirm',
            '/crm/refund-payouts/'.$id.'/cancel'] as $url) {
            $this->get($url)->assertForbidden()->assertSee(OfficeChannel::FIELD_APP_MESSAGE);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_source_and_session_history_remain_readable_but_cannot_review_or_post_field_commands(): void
    {
        $this->prepareCheckout();
        $this->actingAs($this->actor);
        $before = $this->rowDigests();
        $this->get('/crm/cash-sources')->assertOk()->assertDontSee('Kiểm tra biên nhận');
        $this->get('/crm/cash-sessions/'.$this->checkoutSession->id)->assertOk()
            ->assertDontSee('Kiểm tra cấp tiền')->assertDontSee('Nộp tiền cho quản lý');
        foreach (['review', 'post'] as $method) {
            Livewire::test(Sources::class)->call($method)->assertForbidden();
            Livewire::test(CashSessionShow::class, ['session' => $this->checkoutSession->id])->call($method)->assertForbidden();
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_cash_count_approval_and_return_remain_office_actions_and_do_not_post_cash(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->beginCashCount();
        $this->authenticateApiDevice($this->actor);
        $this->postJson('/api/v1/cash-counts/'.$count->id.'/save', ['expected_version' => $count->version,
            'counted_amount' => '490000', 'reason' => 'Đã đếm thiếu10000 và ghi đúng sự việc.'], ['Idempotency-Key' => 'office-count-save'])->assertOk();
        $this->postJson('/api/v1/cash-counts/'.$count->id.'/submit', ['expected_version' => $count->fresh()->version],
            ['Idempotency-Key' => 'office-count-submit'])->assertOk();
        $this->actingAs($this->actor);
        $before = $this->rowDigests(['cash_events', 'cash_sessions']);
        Livewire::test(CountForm::class, ['count' => $count->id, 'decision' => 'return'])->set('form.reason', 'Cần đối chiếu lại số đếm.')
            ->call('review')->call('post')->assertSet('pending', false);
        $this->assertSame('DRAFT', $count->fresh()->status);
        $this->authenticateApiDevice($this->actor);
        $this->postJson('/api/v1/cash-counts/'.$count->id.'/submit', ['expected_version' => $count->fresh()->version],
            ['Idempotency-Key' => 'office-count-resubmit'])->assertOk();
        $this->actingAs($this->actor);
        Livewire::test(CountForm::class, ['count' => $count->id, 'decision' => 'approve'])->call('review')->call('post')
            ->assertSet('pending', false)->assertSet('result.status', 'APPROVED');
        $this->assertSame(['APPROVED', '-10000'], [$count->fresh()->status, $count->fresh()->difference_amount]);
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
    }

    public function test_preexisting_signed_count_form_snapshots_cannot_resume_field_decisions(): void
    {
        $this->prepareCheckout();
        $count = $this->beginCashCount();
        $this->actingAs($this->actor);
        $before = $this->rowDigests();
        foreach (['save', 'submit', 'close', 'unknown'] as $decision) {
            $form = Livewire::test(CountForm::class, ['count' => $count->id, 'decision' => 'approve']);
            $snapshot = $form->snapshot;
            $snapshot['data']['decision'] = $decision;
            unset($snapshot['checksum']);
            $snapshot['checksum'] = Checksum::generate($snapshot);
            $form->snapshot = $snapshot;
            $form->call('post')->assertForbidden();
        }
        $this->assertSame($before, $this->rowDigests());
        $this->assertDatabaseCount(CashCount::class, 1);
    }

    public function test_preexisting_signed_handover_snapshots_cannot_resume_receipt_or_release(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover']);
        [, $line] = $this->sentHandover($receiver);
        $this->actingAs($this->actor);
        $before = $this->rowDigests();
        foreach (['receive', 'release', 'dispute', 'unknown'] as $decision) {
            $form = Livewire::test(LineForm::class, ['line' => $line->id, 'decision' => 'resolve']);
            $snapshot = $form->snapshot;
            $snapshot['data']['decision'] = $decision;
            unset($snapshot['checksum']);
            $snapshot['checksum'] = Checksum::generate($snapshot);
            $form->snapshot = $snapshot;
            $form->call('post')->assertForbidden();
        }
        $this->assertSame($before, $this->rowDigests());
    }
}
