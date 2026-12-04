<?php

namespace Tests\Feature\Payments\Opening;

use App\Livewire\CashSessions\Sources;
use App\Livewire\OpeningReceivables\Form;
use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\CustomerSiteAccount;
use App\Models\Permission;
use App\Models\ReceivableEntry;
use App\Models\Site;
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use App\Modules\Shifts\ShiftCommands;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\CashOpeningCommand;

class FinanceSurfacesTest extends OpeningTestCase
{
    use AuthenticatesApiDevice;

    public function test_full_api_unknown_get_and_missing_account_context_are_read_only_and_scoped(): void
    {
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/customer-accounts?site_id='.$this->site->id)->assertOk()
            ->assertJsonPath('data.0.initialization_status', 'NOT_INITIALIZED')->assertJsonPath('data.0.balance', null)->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/v1/customers/'.$this->customer->id.'/opening-receivable?site_id='.$this->site->id)->assertOk()
            ->assertJsonPath('data.account_id', null)->assertJsonPath('data.version', 0)->assertJsonPath('data.batch', null);
        $this->assertSame(0, CustomerSiteAccount::count());
        $this->assertSame(0, ReceivableEntry::count());
        $other = Site::factory()->create();
        $this->getJson('/api/v1/customer-accounts?site_id='.$other->id)->assertForbidden();
        $this->getJson('/api/v1/customer-accounts?site_id='.$this->site->id.'&unknown=1')->assertUnprocessable();
    }

    public function test_cn19_cn29_api_zero_opening_lookup_replay_and_current_scope_revocation(): void
    {
        $this->frozen();
        $this->authenticateApiDevice($this->actor);
        $input = $this->openingInput('0');
        $result = $this->postJson('/api/v1/opening-receivables', $input, ['Idempotency-Key' => 'surface-zero'])->assertOk()
            ->assertJsonPath('balance', '0')->assertJsonPath('initialization_status', 'READY')->assertJsonPath('operation', 'receivables.opening.post')->json();
        $this->postJson('/api/v1/opening-receivables', $input, ['Idempotency-Key' => 'surface-zero'])->assertOk()->assertJsonPath('document_id', $result['document_id']);
        $url = '/api/v1/request-results?operation=receivables.opening.post&request_key=surface-zero&site_id='.$this->site->id;
        $this->getJson($url)->assertOk()->assertJsonPath('balance', '0');
        $this->getJson('/api/v1/customer-accounts/'.$result['account_id'])->assertOk()
            ->assertJsonPath('data.ledger.total', 1)->assertJsonPath('data.ledger.data.0.signed_amount', '0');
        $this->assertSame(1, ReceivableEntry::count());
        $this->actor->sites()->detach();
        $this->getJson($url)->assertForbidden();
        $this->getJson('/api/v1/customer-accounts/'.$result['account_id'])->assertForbidden();
    }

    public function test_livewire_review_does_not_write_and_post_uses_immutable_confirmed_zero_including_inactive_customer(): void
    {
        $this->frozen();
        $this->customer->update(['is_active' => false]);
        $this->actingAs($this->actor);
        $form = Livewire::test(Form::class, ['customer' => $this->customer->id])->assertSee('Nợ đầu')
            ->set('form.code', 'UI-ZERO')->set('form.opening_amount', '0')->set('form.source_note', '<script>old book</script>')
            ->call('review')->assertHasNoErrors()->assertSee('Kiểm tra trước khi ghi sổ')->assertSeeHtml('&lt;script&gt;old book&lt;/script&gt;');
        $this->assertSame(0, ReceivableEntry::count());
        $form->call('post')->assertHasNoErrors()->assertSet('pending', false)->assertSee('Đã ghi nhận thành công');
        $this->assertSame('0', CustomerSiteAccount::query()->sole()->balance);
        $this->assertSame(1, ReceivableEntry::count());
    }

    public function test_livewire_reviewed_site_cannot_be_written_after_assignment_is_revoked(): void
    {
        $this->frozen();
        $this->actingAs($this->actor);
        $form = Livewire::test(Form::class, ['customer' => $this->customer->id])->set('form.code', 'UI-CHANGED')
            ->set('form.opening_amount', '100')->set('form.source_note', 'Đối chiếu sổ cũ')->call('review')->assertHasNoErrors();
        $this->actor->sites()->detach($this->site);
        $form->call('post')->assertForbidden();
        $this->assertSame(0, ReceivableEntry::count());
    }

    public function test_cash_source_history_escapes_persisted_evidence_and_cannot_confirm_a_receipt_on_crm(): void
    {
        $giver = User::factory()->create();
        $giver->sites()->attach($this->site);
        app(ConfirmCashSource::class)->handle($this->actor, 'source-history-fixture', ['site_id' => $this->site->id,
            'code' => 'CASH-UI', 'confirmed_amount' => '500000', 'giver_id' => $giver->id,
            'receiver_id' => $this->actor->id, 'evidence_note' => '<img src=x onerror=alert(1)>']);
        $this->actingAs($this->actor);
        $before = CashSource::query()->sole()->toArray();
        Livewire::test(Sources::class)->assertSee('CASH-UI')->assertSeeHtml('&lt;img src=x onerror=alert(1)&gt;')
            ->assertDontSee('Kiểm tra biên nhận')->call('review')->assertForbidden();
        Livewire::test(Sources::class)->call('post')->assertForbidden();
        $this->assertSame($before, CashSource::query()->sole()->toArray());
        $this->assertSame($this->actor->id, CashSource::query()->sole()->receiver_id);
        $this->assertSame('500000', CashSource::query()->sole()->confirmed_amount);
    }

    public function test_cash_api_funding_and_result_lookup_never_double_add_opening_amount(): void
    {
        $this->active();
        $opened = app(CashOpeningCommand::class)->handle($this->actor, 'surface-cash-open', $this->site->id, $this->batch->effective_business_period_id,
            ['opening_amount' => '0', 'cash_source_ids' => []]);
        $giver = User::factory()->create();
        $giver->sites()->attach($this->site);
        $source = app(ConfirmCashSource::class)->handle($this->actor, 'surface-source', ['site_id' => $this->site->id, 'code' => 'SURFACE-SOURCE',
            'confirmed_amount' => '200000', 'giver_id' => $giver->id, 'receiver_id' => $this->actor->id, 'evidence_note' => 'Đã nhận tiền mặt bổ sung']);
        $this->authenticateApiDevice($this->actor);
        $input = ['site_id' => $this->site->id, 'shift_id' => $opened['document_id'], 'cash_session_id' => $opened['cash_session_id'], 'version' => 1, 'cash_source_id' => $source['document_id']];
        $this->postJson('/api/v1/cash-sessions/fund', $input, ['Idempotency-Key' => 'surface-funding'])->assertOk()->assertJsonPath('posted_balance', '200000');
        $this->postJson('/api/v1/cash-sessions/fund', $input, ['Idempotency-Key' => 'surface-funding'])->assertOk()->assertJsonPath('posted_balance', '200000');
        $this->getJson('/api/v1/request-results?operation=cash.sessions.fund&request_key=surface-funding&site_id='.$this->site->id)->assertOk()->assertJsonPath('funding_amount', '200000');
        $this->getJson('/api/v1/cash-sessions/'.$opened['cash_session_id'])->assertOk()->assertJsonPath('data.events.0.signed_amount', '0')
            ->assertJsonPath('data.events.1.signed_amount', '200000')->assertJsonCount(2, 'data.events');
        $this->assertSame('200000', CashSession::query()->sole()->posted_balance);
    }

    public function test_opening_source_and_cash_pages_recheck_live_permissions_on_each_request(): void
    {
        $this->frozen();
        $this->actingAs($this->actor);
        $this->get('/crm/customer-accounts')->assertOk()->assertSee('Chưa đối chiếu');
        $this->get('/crm/cash-sources')->assertOk();
        $this->get('/crm/cash-sessions')->assertOk();
        $component = Livewire::test(Form::class, ['customer' => $this->customer->id]);
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach(Permission::query()->where('code', 'payments.view')->sole());
        $component->call('refreshContext')->assertForbidden();
        $this->get('/crm/customer-accounts')->assertForbidden();
    }

    public function test_full_public_shift_open_respects_freeze_and_requires_explicit_cash_opening_after_activation(): void
    {
        $this->frozen();
        $this->domain('PAYMENTS_LEGACY_FROZEN', fn () => app(ShiftCommands::class)->open($this->actor, 'frozen-public', ['site_id' => $this->site->id, 'business_period_id' => $this->batch->legacy_business_period_id]));
        $this->activateFixture();
        $before = DB::table('shifts')->count();
        try {
            app(ShiftCommands::class)->open($this->actor, 'active-public', ['site_id' => $this->site->id, 'business_period_id' => $this->batch->effective_business_period_id]);
            $this->fail('Ca có quỹ cần thông tin mở quỹ tường minh.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('opening', $error->errors());
        }
        $this->assertSame($before, DB::table('shifts')->count());
        $this->assertSame(0, CashSession::count());
    }
}
