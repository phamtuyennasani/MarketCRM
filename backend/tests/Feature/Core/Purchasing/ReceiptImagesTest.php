<?php

namespace Tests\Feature\Core\Purchasing;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\Permission;
use App\Models\PurchasePlan;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Purchasing\Actions\StoreReceiptImage;
use App\Modules\Purchasing\ReceiptAttachmentPolicy;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;

class ReceiptImagesTest extends TestCase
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
        $this->owner = $this->actor(['goods-receipts.create'], [$this->site]);
    }

    public function test_header_only_multipart_upload_replays_body_transport_without_duplicate_file_or_path_leak(): void
    {
        $image = UploadedFile::fake()->image('receipt.png', 150, 100);
        $this->authenticateApiDevice($this->owner);
        $first = $this->post('/api/v1/receipt-images', ['site_id' => $this->site->id, 'image' => $image],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'receipt-image-once'])->assertOk()
            ->assertJsonPath('operation', StoreReceiptImage::OPERATION)->assertJsonPath('site_id', $this->site->id)
            ->assertJsonMissingPath('path')->assertJsonMissingPath('disk');
        $id = $first->json('attachment_id');
        $this->post('/api/v1/receipt-images', ['site_id' => $this->site->id, 'image' => $image, 'request_key' => 'receipt-image-once'],
            ['Accept' => 'application/json'])->assertOk()->assertJsonPath('attachment_id', $id);
        $this->assertEqualsCanonicalizing(['document_id', 'attachment_id', 'mime_type', 'size', 'url', 'operation', 'request_key', 'site_id'], array_keys($first->json()));
        $this->assertStringNotContainsString('purchasing/receipt-images/', $first->getContent());
        $this->assertSame(1, Attachment::count());
        $this->assertSame(1, RequestResult::query()->where('operation', StoreReceiptImage::OPERATION)->count());
        $attachment = Attachment::sole();
        $this->assertSame('GOODS_RECEIPT_IMAGE', $attachment->purpose);
        $this->assertSame($this->site->id, $attachment->site_id);
        $this->assertSame($this->owner->id, $attachment->owner_user_id);
        $this->assertSame('local', $attachment->disk);
        $this->assertCount(1, Storage::disk('local')->allFiles('purchasing/receipt-images'));
        $this->get('/api/v1/receipt-images/'.$id, ['Accept' => 'application/json'])->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Disposition', 'inline')
            ->assertStreamedContent(file_get_contents($image->getRealPath()));
        $changed = UploadedFile::fake()->image('different.png', 151, 100);
        $this->post('/api/v1/receipt-images', ['site_id' => $this->site->id, 'image' => $changed],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'receipt-image-once'])->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->assertSame(1, Attachment::count());
        $this->assertCount(1, Storage::disk('local')->allFiles('purchasing/receipt-images'));
    }

    public function test_unlinked_image_is_only_visible_to_current_owner_with_create_permission_at_its_actual_site(): void
    {
        $image = $this->upload();
        $other = $this->actor(['goods-receipts.view', 'goods-receipts.create'], [$this->site]);
        $this->authenticateApiDevice($other);
        $this->getJson('/api/v1/receipt-images/'.$image->id.'?site_id='.$this->site->id)->assertForbidden();
        $this->authenticateApiDevice($this->owner);
        $this->get('/api/v1/receipt-images/'.$image->id)->assertOk();
        $this->owner->load('sites', 'roles.permissions');
        $this->owner->sites()->detach();
        $this->getJson('/api/v1/receipt-images/'.$image->id.'?site_id='.$this->site->id)->assertForbidden();
        $this->assertFalse(app(ReceiptAttachmentPolicy::class)->view($this->owner, $image));
    }

    public function test_linked_image_uses_receipt_read_permission_instead_of_upload_ownership_and_never_crosses_sites(): void
    {
        $image = $this->upload();
        $receipt = GoodsReceipt::factory()->create(['site_id' => $this->site->id,
            'purchase_plan_id' => PurchasePlan::factory()->sent()->create(['site_id' => $this->site->id])->id]);
        $receipt->attachments()->attach($image, ['created_at' => app(Clock::class)->now()]);
        $reader = $this->actor(['goods-receipts.view'], [$this->site]);
        $otherSite = Site::factory()->create();
        $outsider = $this->actor(['goods-receipts.view', 'goods-receipts.create'], [$otherSite]);
        $this->authenticateApiDevice($this->owner);
        $this->getJson('/api/v1/receipt-images/'.$image->id)->assertForbidden();
        $this->authenticateApiDevice($reader);
        $this->get('/api/v1/receipt-images/'.$image->id)->assertOk();
        $this->authenticateApiDevice($outsider);
        $this->getJson('/api/v1/receipt-images/'.$image->id.'?site_id='.$this->site->id)->assertForbidden();
        $this->getJson('/api/v1/receipt-images/'.$image->id.'?site_id='.$otherSite->id)->assertForbidden();
        $this->authenticateApiDevice($reader);
        $this->site->update(['is_active' => false]);
        $this->get('/api/v1/receipt-images/'.$image->id)->assertOk();
        $reader->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'goods-receipts.view')->sole());
        $this->getJson('/api/v1/receipt-images/'.$image->id)->assertForbidden();
    }

    public function test_upload_replay_after_linking_needs_current_read_access_but_does_not_require_create_permission_again(): void
    {
        $owner = $this->actor(['goods-receipts.create', 'goods-receipts.view'], [$this->site]);
        $file = UploadedFile::fake()->image('replay.png');
        $first = app(StoreReceiptImage::class)->handle($owner, $file, 'replay-after-link', $this->site->id);
        $receipt = GoodsReceipt::factory()->create(['purchase_plan_id' => PurchasePlan::factory()->sent()->create(['site_id' => $this->site->id])->id]);
        $receipt->attachments()->attach($first['attachment_id'], ['created_at' => app(Clock::class)->now()]);
        $role = $owner->roles()->sole();
        $role->permissions()->detach(Permission::query()->where('code', 'goods-receipts.create')->sole());
        $replayed = app(StoreReceiptImage::class)->handle($owner, $file, 'replay-after-link', $this->site->id);
        ksort($first);
        ksort($replayed);
        $this->assertSame($first, $replayed);
        $this->assertSame(1, Attachment::count());
        $this->assertCount(1, Storage::disk('local')->allFiles('purchasing/receipt-images'));
        $role->permissions()->detach(Permission::query()->where('code', 'goods-receipts.view')->sole());
        $this->expectException(AuthorizationException::class);
        app(StoreReceiptImage::class)->handle($owner, $file, 'replay-after-link', $this->site->id);
    }

    public function test_oversize_svg_text_and_excessive_dimensions_are_rejected_without_file_claim_or_audit(): void
    {
        $this->authenticateApiDevice($this->owner);
        foreach ([
            UploadedFile::fake()->image('large.png')->size(3073),
            UploadedFile::fake()->createWithContent('unsafe.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('pretend.png', 'this is not an image'),
            UploadedFile::fake()->image('too-wide.png', 6001, 1),
        ] as $index => $file) {
            $this->post('/api/v1/receipt-images', ['site_id' => $this->site->id, 'image' => $file],
                ['Accept' => 'application/json', 'Idempotency-Key' => 'invalid-image-'.$index])->assertUnprocessable();
        }
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
        $this->assertSame([], Storage::disk('local')->allFiles('purchasing/receipt-images'));
    }

    public function test_upload_requires_active_actor_assignment_create_permission_and_active_site(): void
    {
        $reader = $this->actor(['goods-receipts.view'], [$this->site]);
        $unassigned = $this->actor(['goods-receipts.create'], []);
        foreach ([$reader, $unassigned] as $actor) {
            $this->authenticateApiDevice($actor);
            $this->post('/api/v1/receipt-images', ['site_id' => $this->site->id, 'image' => UploadedFile::fake()->image('denied.png')],
                ['Accept' => 'application/json', 'Idempotency-Key' => 'denied-'.$actor->id])->assertForbidden();
        }
        $this->authenticateApiDevice($this->owner);
        $this->site->update(['is_active' => false]);
        $this->post('/api/v1/receipt-images', ['site_id' => $this->site->id, 'image' => UploadedFile::fake()->image('inactive-site.png')],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'inactive-site'])->assertForbidden();
        $this->site->update(['is_active' => true]);
        // Simulate an external account lock without the model's revoke hook;
        // request middleware/policy must still reread current account state.
        User::query()->whereKey($this->owner->id)->update(['is_active' => false]);
        $this->assertFalse($this->owner->fresh()->is_active);
        $this->post('/api/v1/receipt-images', ['site_id' => $this->site->id, 'image' => UploadedFile::fake()->image('inactive-user.png')],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'inactive-user'])->assertForbidden();
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, RequestResult::count());
        $this->assertSame([], Storage::disk('local')->allFiles('purchasing/receipt-images'));
    }

    public function test_unknown_site_and_client_storage_fields_fail_validation_before_claim_or_file_write(): void
    {
        $this->authenticateApiDevice($this->owner);
        $this->post('/api/v1/receipt-images', ['site_id' => (string) Str::uuid(), 'image' => UploadedFile::fake()->image('unknown-site.png')],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'unknown-image-site'])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        foreach (['path', 'disk', 'owner_user_id', 'purpose'] as $field) {
            $this->post('/api/v1/receipt-images', ['site_id' => $this->site->id, 'image' => UploadedFile::fake()->image('unknown-field.png'), $field => 'client-override'],
                ['Accept' => 'application/json', 'Idempotency-Key' => 'unknown-image-'.$field])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        }
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, RequestResult::count());
        $this->assertSame([], Storage::disk('local')->allFiles('purchasing/receipt-images'));
    }

    public function test_product_purpose_corrupt_cross_site_link_and_unsafe_or_missing_path_cannot_be_served(): void
    {
        $this->authenticateApiDevice($this->owner);
        $productImage = Attachment::factory()->create(['owner_user_id' => $this->owner->id]);
        $this->getJson('/api/v1/receipt-images/'.$productImage->id)->assertForbidden();
        $image = $this->upload();
        $image->update(['path' => 'purchasing/receipt-images/../../private.txt']);
        $this->getJson('/api/v1/receipt-images/'.$image->id)->assertNotFound();
        $image->update(['path' => 'purchasing/receipt-images/'.$image->id.'.png']);
        Storage::disk('local')->delete($image->path);
        $this->getJson('/api/v1/receipt-images/'.$image->id)->assertNotFound();
        $otherSite = Site::factory()->create();
        $receipt = GoodsReceipt::factory()->create(['purchase_plan_id' => PurchasePlan::factory()->sent()->create(['site_id' => $otherSite->id])->id]);
        $receipt->attachments()->attach($image, ['created_at' => app(Clock::class)->now()]);
        $this->assertFalse(app(ReceiptAttachmentPolicy::class)->view($this->owner, $image));
        $this->getJson('/api/v1/receipt-images/'.$image->id)->assertForbidden();
    }

    public function test_failed_attachment_database_write_removes_private_file_and_rolls_back_claim_and_audit(): void
    {
        $event = 'eloquent.created: '.Attachment::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected receipt image failure.'));
        try {
            $this->upload();
            $this->fail('Upload persistence failure must reach the transaction owner.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected receipt image failure.', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
        $this->assertSame([], Storage::disk('local')->allFiles('purchasing/receipt-images'));
    }

    public function test_conflicting_header_body_keys_and_invalid_site_type_do_not_upload_a_file(): void
    {
        $this->authenticateApiDevice($this->owner);
        $this->post('/api/v1/receipt-images', ['site_id' => $this->site->id, 'image' => UploadedFile::fake()->image('conflict.png'), 'request_key' => 'body-key'],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'header-key'])->assertUnprocessable()->assertJsonValidationErrors('request_key', 'details.errors');
        $this->post('/api/v1/receipt-images', ['site_id' => [$this->site->id], 'image' => UploadedFile::fake()->image('bad-site.png')],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'bad-site'])->assertUnprocessable()->assertJsonValidationErrors('site_id', 'details.errors');
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, RequestResult::count());
        $this->assertSame([], Storage::disk('local')->allFiles('purchasing/receipt-images'));
    }

    private function upload(): Attachment
    {
        $result = app(StoreReceiptImage::class)->handle($this->owner, UploadedFile::fake()->image('receipt.png'), 'upload-once', $this->site->id);

        return Attachment::query()->findOrFail($result['attachment_id']);
    }

    private function actor(array $permissions, array $sites): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        foreach ($permissions as $code) {
            $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'is_site_scoped' => true]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->attach($role);
        $user->sites()->attach(collect($sites)->pluck('id'));

        return $user;
    }
}
