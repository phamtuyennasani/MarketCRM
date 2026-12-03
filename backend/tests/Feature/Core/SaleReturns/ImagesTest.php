<?php

namespace Tests\Feature\Core\SaleReturns;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Modules\Sales\Attachments\SaleReturnAttachments;
use App\Modules\Sales\Attachments\StoreSaleReturnImage;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;

class ImagesTest extends TestCase
{
    use AuthenticatesApiDevice;
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private Site $site;

    private User $owner;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->site = Site::factory()->create();
        $this->owner = $this->actor(['sales.view', 'sales.return']);
    }

    public function test_private_api_upload_without_stock_permissions_replays_once_and_web_and_api_stream_safe_images(): void
    {
        $this->authenticateApiDevice($this->owner);
        $file = UploadedFile::fake()->image('return.png', 120, 80);
        $first = $this->post('/api/v1/sale-return-images', ['site_id' => $this->site->id, 'image' => $file],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'return-image-once'])->assertOk()->assertJsonPath('operation', SaleReturnAttachments::OPERATION);
        $id = $first->json('attachment_id');
        $this->post('/api/v1/sale-return-images', ['site_id' => $this->site->id, 'image' => $file, 'request_key' => 'return-image-once'],
            ['Accept' => 'application/json'])->assertOk()->assertJsonPath('attachment_id', $id);
        $this->assertEqualsCanonicalizing(['document_id', 'attachment_id', 'mime_type', 'size', 'url', 'operation', 'request_key', 'site_id'], array_keys($first->json()));
        $this->assertStringNotContainsString('sales/sale-return-images/', $first->getContent());
        $this->assertSame(SaleReturnAttachments::PURPOSE, Attachment::query()->sole()->purpose);
        $this->assertDatabaseCount('attachments', 1);
        $this->assertDatabaseCount('request_results', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->get('/api/v1/sale-return-images/'.$id)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Disposition', 'inline');
        $this->withHeader('Authorization', '')->actingAs($this->owner, 'web')->get('/crm/sale-return-images/'.$id)->assertOk();
        $this->authenticateApiDevice($this->owner);
        $this->post('/api/v1/sale-return-images', ['site_id' => $this->site->id, 'image' => UploadedFile::fake()->image('changed.png', 121, 80)],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'return-image-once'])->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->assertDatabaseCount('attachments', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_linked_image_uses_current_sales_read_acl_and_history_assignment_without_requiring_write_or_stock_access(): void
    {
        $image = $this->upload();
        $return = $this->source([$image->id]);
        DB::transaction(fn () => app(SaleReturnAttachments::class)->claim($this->owner, $this->site->id, [$image->id], $return->id));
        $reader = $this->actor(['sales.view']);
        $this->authenticateApiDevice($reader);
        $this->getJson('/api/v1/sale-return-images/'.$image->id)->assertForbidden();
        $return->update(['status' => 'POSTED']);
        $this->get('/api/v1/sale-return-images/'.$image->id)->assertOk();
        $this->site->update(['is_active' => false]);
        $this->get('/api/v1/sale-return-images/'.$image->id)->assertOk();
        $reader->load('roles.permissions', 'sites');
        $reader->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'sales.view')->sole());
        $this->getJson('/api/v1/sale-return-images/'.$image->id)->assertForbidden();
        $this->assertFalse(app(SaleReturnAttachments::class)->view($reader, $image));
    }

    public function test_unlinked_image_requires_current_owner_return_and_view_permissions_and_active_site(): void
    {
        $image = $this->upload();
        $this->authenticateApiDevice($this->actor(['sales.view', 'sales.return']));
        $this->getJson('/api/v1/sale-return-images/'.$image->id)->assertForbidden();
        $this->authenticateApiDevice($this->owner);
        $this->get('/api/v1/sale-return-images/'.$image->id)->assertOk();
        $this->owner->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'sales.return')->sole());
        $this->getJson('/api/v1/sale-return-images/'.$image->id)->assertForbidden();
        $this->site->update(['is_active' => false]);
        $this->assertFalse(app(SaleReturnAttachments::class)->create($this->owner, $this->site->id));
    }

    public function test_claim_requires_the_return_transaction_and_rolls_back_with_it(): void
    {
        $image = $this->upload();
        $return = $this->source([$image->id]);
        try {
            app(SaleReturnAttachments::class)->claim($this->owner, $this->site->id, [$image->id], $return->id);
            $this->fail('Claim must join the return transaction.');
        } catch (LogicException) {
            $this->assertNull($image->fresh()->bound_source_id);
        }
        try {
            DB::transaction(function () use ($image, $return): void {
                app(SaleReturnAttachments::class)->claim($this->owner, $this->site->id, [$image->id], $return->id);
                throw new RuntimeException('Abort the return.');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Abort the return.', $exception->getMessage());
        }
        $this->assertNull($image->fresh()->bound_source_type);
        DB::transaction(fn () => app(SaleReturnAttachments::class)->claim($this->owner, $this->site->id, [$image->id], $return->id));
        $this->assertSame('SALE_RETURN', $image->fresh()->bound_source_type);
        $this->assertSame($return->id, $image->fresh()->bound_source_id);
    }

    public function test_claim_rejects_another_owner_site_purpose_or_second_return_without_rebinding(): void
    {
        $image = $this->upload();
        $other = $this->actor(['sales.view', 'sales.return']);
        $wrongPurpose = Attachment::factory()->create(['owner_user_id' => $this->owner->id, 'site_id' => $this->site->id, 'purpose' => 'WASTE_IMAGE']);
        $otherSite = Site::factory()->create();
        $wrongSite = Attachment::factory()->create(['owner_user_id' => $this->owner->id, 'site_id' => $otherSite->id, 'purpose' => SaleReturnAttachments::PURPOSE]);
        foreach ([[$other, $image], [$this->owner, $wrongPurpose], [$this->owner, $wrongSite]] as [$actor, $candidate]) {
            $return = $this->source([$candidate->id], $actor);
            try {
                DB::transaction(fn () => app(SaleReturnAttachments::class)->claim($actor, $this->site->id, [$candidate->id], $return->id));
                $this->fail('Cross owner/site/purpose claim must fail.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('attachment_ids.0', $exception->errors());
            }
        }
        $first = $this->source([$image->id]);
        DB::transaction(fn () => app(SaleReturnAttachments::class)->claim($this->owner, $this->site->id, [$image->id], $first->id));
        $second = $this->source([$image->id]);
        try {
            DB::transaction(fn () => app(SaleReturnAttachments::class)->claim($this->owner, $this->site->id, [$image->id], $second->id));
            $this->fail('One image cannot belong to two returns.');
        } catch (ValidationException) {
            $this->assertSame($first->id, $image->fresh()->bound_source_id);
        }
    }

    public function test_claim_rejects_wrong_manifest_and_finalized_source_and_duplicate_ids(): void
    {
        $image = $this->upload();
        $return = $this->source([]);
        foreach ([[$image->id], [$image->id, $image->id]] as $ids) {
            try {
                DB::transaction(fn () => app(SaleReturnAttachments::class)->claim($this->owner, $this->site->id, $ids, $return->id));
                $this->fail('Claim input must match the exact valid source manifest.');
            } catch (ValidationException) {
                $this->assertNull($image->fresh()->bound_source_id);
            }
        }
        $tooMany = array_map(fn (): string => (string) Str::uuid(), range(1, 11));
        try {
            DB::transaction(fn () => app(SaleReturnAttachments::class)->claim($this->owner, $this->site->id, $tooMany, $return->id));
            $this->fail('A return accepts at most ten images.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('attachment_ids', $exception->errors());
        }
        $return->update(['attachment_ids' => [$image->id], 'status' => 'POSTED']);
        $this->expectException(ValidationException::class);
        DB::transaction(fn () => app(SaleReturnAttachments::class)->claim($this->owner, $this->site->id, [$image->id], $return->id));
    }

    public function test_upload_replay_after_final_binding_uses_current_read_permission_without_return_permission(): void
    {
        $file = UploadedFile::fake()->image('bound.png');
        $store = app(StoreSaleReturnImage::class);
        $first = $store->handle($this->owner, $file, 'bound-image', $this->site->id);
        $return = $this->source([$first['attachment_id']]);
        DB::transaction(fn () => app(SaleReturnAttachments::class)->claim($this->owner, $this->site->id, [$first['attachment_id']], $return->id));
        $return->update(['status' => 'POSTED']);
        $this->owner->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'sales.return')->sole());
        $this->assertEquals($first, $store->handle($this->owner, $file, 'bound-image', $this->site->id));
        $this->assertDatabaseCount('attachments', 1);
        $this->owner->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'sales.view')->sole());
        $this->expectException(AuthorizationException::class);
        $store->handle($this->owner, $file, 'bound-image', $this->site->id);
    }

    public function test_strict_upload_dto_mime_size_dimensions_and_idempotency_mismatch_write_nothing(): void
    {
        $this->authenticateApiDevice($this->owner);
        foreach (['purpose', 'path', 'owner_user_id', 'bound_source_id', 'disk'] as $field) {
            $this->post('/api/v1/sale-return-images', ['site_id' => $this->site->id, 'image' => UploadedFile::fake()->image('safe.png'), $field => 'tamper'],
                ['Accept' => 'application/json', 'Idempotency-Key' => 'unknown-'.$field])->assertUnprocessable();
        }
        foreach ([UploadedFile::fake()->create('text.jpg', 1, 'text/plain'), UploadedFile::fake()->image('big.png')->size(3073),
            UploadedFile::fake()->image('wide.png', 6001, 1)] as $index => $file) {
            $this->post('/api/v1/sale-return-images', ['site_id' => $this->site->id, 'image' => $file],
                ['Accept' => 'application/json', 'Idempotency-Key' => 'invalid-'.$index])->assertUnprocessable();
        }
        $this->post('/api/v1/sale-return-images', ['site_id' => $this->site->id, 'image' => UploadedFile::fake()->image('safe.png'), 'request_key' => 'body'],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'header'])->assertUnprocessable();
        $this->assertDatabaseCount('attachments', 0);
        $this->assertDatabaseCount('request_results', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_manifest_tampering_cross_site_and_storage_path_cannot_expose_an_image(): void
    {
        $image = $this->upload();
        $return = $this->source([$image->id]);
        DB::transaction(fn () => app(SaleReturnAttachments::class)->claim($this->owner, $this->site->id, [$image->id], $return->id));
        $return->update(['status' => 'POSTED']);
        $this->authenticateApiDevice($this->owner);
        $image->update(['path' => 'sales/sale-return-images/../../private.txt']);
        $this->getJson('/api/v1/sale-return-images/'.$image->id)->assertNotFound();
        $return->update(['attachment_ids' => []]);
        $this->getJson('/api/v1/sale-return-images/'.$image->id)->assertForbidden();
        $return->update(['attachment_ids' => [$image->id]]);
        $outsider = $this->actor(['sales.view', 'sales.return'], Site::factory()->create());
        $this->authenticateApiDevice($outsider);
        $this->getJson('/api/v1/sale-return-images/'.$image->id.'?site_id='.$this->site->id)->assertForbidden();
    }

    public function test_other_image_purpose_endpoints_and_revoked_api_device_cannot_open_the_return_file(): void
    {
        $image = $this->upload();
        $device = $this->authenticateApiDevice($this->owner);
        $this->getJson('/api/v1/receipt-images/'.$image->id)->assertForbidden();
        $this->getJson('/api/v1/waste-images/'.$image->id)->assertForbidden();
        $device->update(['revoked_at' => now()]);
        $this->getJson('/api/v1/sale-return-images/'.$image->id)->assertUnauthorized();
    }

    public function test_failed_attachment_persistence_rolls_back_result_audit_and_private_file(): void
    {
        $event = 'eloquent.created: '.Attachment::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected return image failure.'));
        try {
            $this->upload();
            $this->fail('Upload failure must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected return image failure.', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function upload(): Attachment
    {
        $result = app(StoreSaleReturnImage::class)->handle($this->owner, UploadedFile::fake()->image('evidence.png'), 'image-once', $this->site->id);

        return Attachment::query()->findOrFail($result['attachment_id']);
    }

    private function source(array $ids, ?User $actor = null): SaleReturn
    {
        $actor ??= $this->owner;
        $shift = Shift::query()->where('site_id', $this->site->id)->first() ?? Shift::factory()->create(['site_id' => $this->site->id]);
        $sale = Sale::factory()->create(['site_id' => $this->site->id, 'shift_id' => $shift->id,
            'business_period_id' => $shift->business_period_id, 'seller_id' => $actor->id]);

        return SaleReturn::factory()->create(['sale_id' => $sale->id, 'site_id' => $this->site->id, 'shift_id' => $shift->id,
            'business_period_id' => $shift->business_period_id, 'status' => 'POSTING', 'created_by' => $actor->id, 'posted_by' => $actor->id, 'attachment_ids' => $ids]);
    }

    private function actor(array $permissions, ?Site $site = null): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        foreach ($permissions as $code) {
            $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'is_site_scoped' => true]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->attach($role);
        $user->sites()->attach($site ?? $this->site);

        return $user;
    }
}
