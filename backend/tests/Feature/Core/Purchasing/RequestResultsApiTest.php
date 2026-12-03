<?php

namespace Tests\Feature\Core\Purchasing;

use App\Models\BusinessPeriod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\Actions\StoreReceiptImage;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;
use Tests\Unit\Shared\FrozenClock;

class RequestResultsApiTest extends TestCase
{
    use AuthenticatesApiDevice;
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private User $actor;

    private Site $site;

    private Supplier $supplier;

    private Product $product;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T18:00:00.123456Z')));
        $this->site = Site::factory()->create(['opening_status' => 'READY_TO_OPERATE', 'ready_at' => app(Clock::class)->now()]);
        $this->supplier = Supplier::factory()->create();
        $this->product = Product::factory()->create();
        $this->actor = User::factory()->create();
        $this->actor->roles()->attach(Role::where('code', 'manager')->sole());
        $this->actor->sites()->attach($this->site);
    }

    public function test_all_five_plan_operations_return_original_public_results_after_later_state_changes_without_business_writes(): void
    {
        $commands = app(PurchasePlanCommands::class);
        $saved = $commands->save($this->actor, 'lookup-save', $this->input());
        $sent = $commands->send($this->actor, $saved['document_id'], 'lookup-send', ['site_id' => $this->site->id, 'version' => 1]);
        $copy = $commands->copy($this->actor, $saved['document_id'], 'lookup-copy', ['site_id' => $this->site->id, 'version' => 2,
            'code' => 'PP-LOOKUP-COPY', 'expected_date' => '2026-12-04']);
        $cancelled = $commands->cancel($this->actor, $copy['document_id'], 'lookup-cancel', ['site_id' => $this->site->id, 'version' => 1, 'reason' => 'Không dùng bản sao.']);
        $closed = $commands->closeShort($this->actor, $saved['document_id'], 'lookup-close', ['site_id' => $this->site->id, 'version' => 2, 'reason' => 'Không giao tiếp.']);
        $this->authenticateApiDevice($this->actor);
        foreach ([['save', 'lookup-save', $saved], ['send', 'lookup-send', $sent], ['copy', 'lookup-copy', $copy],
            ['cancel', 'lookup-cancel', $cancelled], ['close-short', 'lookup-close', $closed]] as [$operation, $key, $result]) {
            $expected = [...$result, 'operation' => 'purchasing.purchase-plan.'.$operation, 'request_key' => $key, 'site_id' => $this->site->id];
            $response = $this->getJson($this->url('purchasing.purchase-plan.'.$operation, $key))->assertOk();
            $this->assertEquals($expected, $response->json());
            $this->assertStringNotContainsString('payload_hash', $response->getContent());
            $this->assertStringNotContainsString('optional_expected_cost', $response->getContent());
        }
        $this->assertDatabaseCount('request_results', 5);
        $this->assertDatabaseCount('purchase_plans', 2);
        $this->assertDatabaseCount('stock_events', 0);
    }

    public function test_lost_receive_response_can_be_looked_up_after_shift_changes_without_creating_another_receipt(): void
    {
        $period = BusinessPeriod::factory()->active()->create();
        $shift = Shift::factory()->create(['site_id' => $this->site->id, 'business_period_id' => $period->id]);
        $plan = PurchasePlan::factory()->sent()->create(['site_id' => $this->site->id, 'supplier_id' => $this->supplier->id]);
        $line = PurchasePlanLine::factory()->create(['purchase_plan_id' => $plan->id, 'product_id' => $this->product->id]);
        $result = app(ReceiveGoods::class)->handle($this->actor, $plan->id, 'lost-receipt', ['site_id' => $this->site->id,
            'expected_shift_id' => $shift->id, 'version' => 1, 'lines' => [['purchase_plan_line_id' => $line->id, 'accepted_qty' => '1']]]);
        $shift->update(['status' => 'COUNTING']);
        $this->authenticateApiDevice($this->actor);
        $response = $this->getJson($this->url('purchasing.goods-receipt.receive', 'lost-receipt'))->assertOk();
        $this->assertEquals([...$result, 'operation' => 'purchasing.goods-receipt.receive', 'request_key' => 'lost-receipt', 'site_id' => $this->site->id], $response->json());
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('stock_events', 1);
        $this->assertDatabaseCount('request_results', 1);
    }

    public function test_real_uploaded_image_lookup_returns_safe_metadata_and_a_current_private_route(): void
    {
        Storage::fake('local');
        $result = app(StoreReceiptImage::class)->handle($this->actor, UploadedFile::fake()->image('receipt.png', 10, 10), 'lost-image', $this->site->id);
        $this->authenticateApiDevice($this->actor);
        $response = $this->getJson($this->url(StoreReceiptImage::OPERATION, 'lost-image'))->assertOk()->assertJsonPath('attachment_id', $result['attachment_id']);
        $this->assertEqualsCanonicalizing(['document_id', 'attachment_id', 'mime_type', 'size', 'url', 'operation', 'request_key', 'site_id'], array_keys($response->json()));
        $this->assertSame(route('purchasing.receipt-images.show', ['attachment' => $result['attachment_id']]), $response->json('url'));
        $this->assertStringNotContainsString('path', $response->getContent());
        $this->assertStringNotContainsString('disk', $response->getContent());
        $this->assertDatabaseCount('attachments', 1);
    }

    public function test_lookup_requires_current_plan_read_permission_even_for_the_original_actor(): void
    {
        app(PurchasePlanCommands::class)->save($this->actor, 'read-revoked', $this->input());
        $this->authenticateApiDevice($this->actor);
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach(Permission::whereIn('code', ['purchase-plans.view', 'goods-receipts.view', 'goods-receipts.create'])->pluck('id'));
        $this->getJson($this->url('purchasing.purchase-plan.save', 'read-revoked'))->assertForbidden();
        RequestResult::query()->create(['operation' => 'purchasing.purchase-plan.save', 'request_key' => 'revoked-pending', 'site_id' => $this->site->id,
            'actor_user_id' => $this->actor->id, 'payload_hash' => str_repeat('b', 64)]);
        $this->getJson($this->url('purchasing.purchase-plan.save', 'revoked-pending'))->assertForbidden();
        $this->assertDatabaseCount('request_results', 2);
    }

    public function test_other_actor_cannot_lookup_a_known_key_even_with_full_source_read_permission(): void
    {
        app(PurchasePlanCommands::class)->save($this->actor, 'other-actor', $this->input());
        $other = User::factory()->create();
        $other->roles()->attach(Role::where('code', 'manager')->sole());
        $other->sites()->attach($this->site);
        $this->authenticateApiDevice($other);
        $this->getJson($this->url('purchasing.purchase-plan.save', 'other-actor'))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
    }

    public function test_lookup_never_returns_a_source_from_a_different_site_or_a_mismatched_result_reference(): void
    {
        $first = app(PurchasePlanCommands::class)->save($this->actor, 'scope-key', $this->input());
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $this->authenticateApiDevice($this->actor);
        $this->getJson($this->url('purchasing.purchase-plan.save', 'scope-key', ['site_id' => $other->id]))->assertNotFound();
        $record = RequestResult::where('request_key', 'scope-key')->sole();
        $record->update(['site_id' => $other->id]);
        $this->getJson($this->url('purchasing.purchase-plan.save', 'scope-key', ['site_id' => $other->id]))->assertNotFound();
        $record->update(['site_id' => $this->site->id, 'result_payload' => [...$first, 'document_id' => (string) Str::uuid()]]);
        $this->getJson($this->url('purchasing.purchase-plan.save', 'scope-key'))->assertNotFound();
    }

    public function test_lookup_rejects_unregistered_operations_missing_fields_and_attempts_to_override_actor_or_model(): void
    {
        $this->authenticateApiDevice($this->actor);
        foreach ([[], ['operation' => 'catalog.products.save', 'request_key' => 'key', 'site_id' => $this->site->id],
            ['operation' => 'purchasing.purchase-plan.save', 'request_key' => 'has space', 'site_id' => $this->site->id],
            ['operation' => 'purchasing.purchase-plan.save', 'request_key' => 'key', 'site_id' => $this->site->id, 'actor_user_id' => $this->actor->id],
            ['operation' => 'purchasing.purchase-plan.save', 'request_key' => 'key', 'site_id' => $this->site->id, 'model' => PurchasePlan::class]] as $filters) {
            $this->getJson('/api/v1/request-results?'.http_build_query($filters))->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        }
        $this->assertDatabaseCount('request_results', 0);
    }

    public function test_missing_result_is_indeterminate_and_an_uncompleted_owned_row_returns_retryable_in_progress(): void
    {
        $this->authenticateApiDevice($this->actor);
        $this->getJson($this->url('purchasing.purchase-plan.save', 'not-yet-known'))->assertNotFound()
            ->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND')->assertJsonPath('message', 'Chưa có kết quả xác định. Giữ nguyên mã yêu cầu để tra lại hoặc gửi lại cùng lệnh.');
        RequestResult::query()->create(['operation' => 'purchasing.purchase-plan.save', 'request_key' => 'processing', 'site_id' => $this->site->id,
            'actor_user_id' => $this->actor->id, 'payload_hash' => str_repeat('a', 64)]);
        $this->getJson($this->url('purchasing.purchase-plan.save', 'processing'))->assertStatus(202)->assertHeader('Retry-After', '1')
            ->assertJsonPath('code', 'REQUEST_IN_PROGRESS')->assertJsonPath('operation', 'purchasing.purchase-plan.save')->assertJsonPath('request_key', 'processing');
        $this->assertDatabaseCount('purchase_plans', 0);
    }

    public function test_revoked_api_device_and_locked_account_cannot_continue_polling_owned_results(): void
    {
        app(PurchasePlanCommands::class)->save($this->actor, 'device-key', $this->input());
        $device = $this->authenticateApiDevice($this->actor);
        $device->update(['revoked_at' => app(Clock::class)->now()]);
        $this->getJson($this->url('purchasing.purchase-plan.save', 'device-key'))->assertUnauthorized();
        $this->authenticateApiDevice($this->actor);
        DB::table('users')->where('id', $this->actor->id)->update(['is_active' => false]);
        $this->getJson($this->url('purchasing.purchase-plan.save', 'device-key'))->assertForbidden();
    }

    /** @param array<string, mixed> $overrides */
    private function url(string $operation, string $key, array $overrides = []): string
    {
        return '/api/v1/request-results?'.http_build_query(['operation' => $operation, 'request_key' => $key, 'site_id' => $this->site->id, ...$overrides]);
    }

    /** @return array<string, mixed> */
    private function input(): array
    {
        return ['site_id' => $this->site->id, 'supplier_id' => $this->supplier->id, 'code' => 'PP-LOOKUP', 'expected_date' => '2026-12-03',
            'lines' => [['product_id' => $this->product->id, 'planned_qty' => '100']]];
    }
}
