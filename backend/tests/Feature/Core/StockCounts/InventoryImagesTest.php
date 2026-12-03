<?php

namespace Tests\Feature\Core\StockCounts;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockConditionChange;
use App\Models\StockCount;
use App\Models\User;
use App\Models\WasteDocument;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Modules\Inventory\Attachments\StoreInventoryImage;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;

class InventoryImagesTest extends TestCase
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
        $this->owner = $this->actor(['wastage.create', 'inventory.count', 'hold.create']);
    }

    public static function purposes(): array
    {
        return [[InventoryAttachments::WASTE_IMAGE], [InventoryAttachments::STOCK_COUNT_IMAGE], [InventoryAttachments::STOCK_CONDITION_IMAGE]];
    }

    #[DataProvider('purposes')]
    public function test_private_upload_replays_once_and_each_api_and_web_route_enforces_its_own_purpose(string $purpose): void
    {
        $type = InventoryAttachments::type($purpose);
        $file = UploadedFile::fake()->image('evidence.png', 150, 100);
        $this->authenticateApiDevice($this->owner);
        $first = $this->post('/api/v1/'.$type['segment'], ['site_id' => $this->site->id, 'image' => $file],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'image-once'])->assertOk()->assertJsonPath('operation', $type['operation']);
        $id = $first->json('attachment_id');
        $this->post('/api/v1/'.$type['segment'], ['site_id' => $this->site->id, 'image' => $file, 'request_key' => 'image-once'],
            ['Accept' => 'application/json'])->assertOk()->assertJsonPath('attachment_id', $id);
        $this->assertEqualsCanonicalizing(['document_id', 'attachment_id', 'mime_type', 'size', 'url', 'operation', 'request_key', 'site_id'], array_keys($first->json()));
        $this->assertStringNotContainsString('inventory/'.$type['segment'].'/', $first->getContent());
        $this->assertSame(1, Attachment::count());
        $this->assertSame(1, RequestResult::query()->where('operation', $type['operation'])->count());
        $attachment = Attachment::sole();
        $this->assertSame($purpose, $attachment->purpose);
        $this->assertNull($attachment->bound_source_type);
        $this->assertNull($attachment->bound_source_id);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->get('/api/v1/'.$type['segment'].'/'.$id, ['Accept' => 'application/json'])->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Disposition', 'inline');
        $this->withHeader('Authorization', '')->actingAs($this->owner, 'web')->get('/crm/'.$type['segment'].'/'.$id)->assertOk();
        $this->authenticateApiDevice($this->owner);
        foreach (self::purposes() as [$other]) {
            if ($other !== $purpose) {
                $this->getJson('/api/v1/'.InventoryAttachments::type($other)['segment'].'/'.$id.'?purpose='.$purpose)->assertForbidden();
            }
        }
        $this->post('/api/v1/'.$type['segment'], ['site_id' => $this->site->id, 'image' => UploadedFile::fake()->image('changed.png', 151, 100)],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'image-once'])->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->assertSame(1, Attachment::count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    #[DataProvider('purposes')]
    public function test_linked_images_use_current_document_read_acl_instead_of_upload_ownership(string $purpose): void
    {
        $type = InventoryAttachments::type($purpose);
        $image = $this->upload($purpose);
        $shift = Shift::factory()->counting()->create(['site_id' => $this->site->id]);
        $source = $type['model']::factory()->create(['site_id' => $this->site->id, 'shift_id' => $shift->id, 'attachment_ids' => [$image->id]]);
        DB::transaction(fn () => app(InventoryAttachments::class)->claim($this->owner, $this->site->id, $purpose, [$image->id], $type['source_type'], $source->id));
        $reader = $this->actor([]);
        $this->authenticateApiDevice($reader);
        $this->get('/api/v1/'.$type['segment'].'/'.$image->id)->assertOk();
        $this->site->update(['is_active' => false]);
        $this->get('/api/v1/'.$type['segment'].'/'.$image->id)->assertOk();
        $reader->load('sites', 'roles.permissions');
        $reader->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'shifts.view')->sole());
        $this->getJson('/api/v1/'.$type['segment'].'/'.$image->id)->assertForbidden();
        $this->assertFalse(app(InventoryAttachments::class)->view($reader, $image, $purpose));
        $outsider = $this->actor([], Site::factory()->create());
        $this->authenticateApiDevice($outsider);
        $this->getJson('/api/v1/'.$type['segment'].'/'.$image->id.'?site_id='.$this->site->id)->assertForbidden();
    }

    public function test_unlinked_image_requires_current_owner_create_permission_and_active_site(): void
    {
        $image = $this->upload(InventoryAttachments::STOCK_COUNT_IMAGE);
        $other = $this->actor(['inventory.count']);
        $this->authenticateApiDevice($other);
        $this->getJson('/api/v1/stock-count-images/'.$image->id)->assertForbidden();
        $this->authenticateApiDevice($this->owner);
        $this->get('/api/v1/stock-count-images/'.$image->id)->assertOk();
        $this->owner->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'inventory.count')->sole());
        $this->getJson('/api/v1/stock-count-images/'.$image->id)->assertForbidden();
        $this->site->update(['is_active' => false]);
        $this->assertFalse(app(InventoryAttachments::class)->view($this->owner, $image, InventoryAttachments::STOCK_COUNT_IMAGE));
    }

    public function test_claim_is_transactional_and_same_source_can_be_retained_by_another_authorized_editor(): void
    {
        $image = $this->upload(InventoryAttachments::STOCK_COUNT_IMAGE);
        $count = $this->countWithImages([$image->id]);
        try {
            app(InventoryAttachments::class)->claim($this->owner, $this->site->id, $image->purpose, [$image->id], 'STOCK_COUNT', $count->id);
            $this->fail('Claim must join the document transaction.');
        } catch (LogicException) {
            $this->assertNull($image->fresh()->bound_source_id);
        }
        try {
            DB::transaction(function () use ($image, $count): void {
                app(InventoryAttachments::class)->claim($this->owner, $this->site->id, $image->purpose, [$image->id], 'STOCK_COUNT', $count->id);
                throw new RuntimeException('Rollback attachment claim.');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Rollback attachment claim.', $exception->getMessage());
        }
        $this->assertNull($image->fresh()->bound_source_id);
        DB::transaction(fn () => app(InventoryAttachments::class)->claim($this->owner, $this->site->id, $image->purpose, [$image->id], 'STOCK_COUNT', $count->id));
        $editor = $this->actor(['inventory.count']);
        DB::transaction(fn () => app(InventoryAttachments::class)->claim($editor, $this->site->id, $image->purpose, [$image->id], 'STOCK_COUNT', $count->id));
        $this->assertSame($count->id, $image->fresh()->bound_source_id);
        $this->assertSame($this->owner->id, $image->fresh()->owner_user_id);
        $count->update(['attachment_ids' => []]);
        $this->assertFalse(app(InventoryAttachments::class)->view($editor, $image, $image->purpose));
        $this->assertSame($count->id, $image->fresh()->bound_source_id);
    }

    public function test_an_image_cannot_be_claimed_by_another_owner_site_purpose_or_second_document(): void
    {
        $image = $this->upload(InventoryAttachments::WASTE_IMAGE);
        $shift = Shift::factory()->create(['site_id' => $this->site->id]);
        $source = WasteDocument::factory()->create(['site_id' => $this->site->id, 'shift_id' => $shift->id, 'attachment_ids' => [$image->id]]);
        $otherOwner = $this->actor(['wastage.create']);
        $otherSite = Site::factory()->create();
        $otherShift = Shift::factory()->create(['site_id' => $otherSite->id]);
        $otherDocument = WasteDocument::factory()->create(['site_id' => $otherSite->id, 'shift_id' => $otherShift->id]);
        $wrongPurpose = StockConditionChange::factory()->create(['site_id' => $this->site->id, 'shift_id' => $source->shift_id, 'business_period_id' => $source->business_period_id]);
        foreach ([[$otherOwner, $source, InventoryAttachments::WASTE_IMAGE, 'WASTE_DOCUMENT'],
            [$this->actor(['wastage.create'], $otherSite), $otherDocument, InventoryAttachments::WASTE_IMAGE, 'WASTE_DOCUMENT'],
            [$this->owner, $wrongPurpose, InventoryAttachments::STOCK_CONDITION_IMAGE, 'STOCK_CONDITION_CHANGE']] as [$actor, $document, $purpose, $sourceType]) {
            try {
                DB::transaction(fn () => app(InventoryAttachments::class)->claim($actor, $document->site_id, $purpose, [$image->id], $sourceType, $document->id));
                $this->fail('An image must not cross owner/site/purpose.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('attachment_ids.0', $exception->errors());
            }
        }
        DB::transaction(fn () => app(InventoryAttachments::class)->claim($this->owner, $this->site->id, $image->purpose, [$image->id], 'WASTE_DOCUMENT', $source->id));
        $second = WasteDocument::factory()->create(['site_id' => $this->site->id, 'shift_id' => $source->shift_id, 'business_period_id' => $source->business_period_id]);
        $this->expectException(ValidationException::class);
        DB::transaction(fn () => app(InventoryAttachments::class)->claim($this->owner, $this->site->id, $image->purpose, [$image->id], 'WASTE_DOCUMENT', $second->id));
    }

    public function test_upload_replay_after_binding_checks_read_permission_without_requiring_write_again(): void
    {
        $file = UploadedFile::fake()->image('evidence.png');
        $store = app(StoreInventoryImage::class);
        $first = $store->handle($this->owner, $file, 'bound-replay', $this->site->id, InventoryAttachments::STOCK_COUNT_IMAGE);
        $count = $this->countWithImages([$first['attachment_id']]);
        DB::transaction(fn () => app(InventoryAttachments::class)->claim($this->owner, $this->site->id, InventoryAttachments::STOCK_COUNT_IMAGE, [$first['attachment_id']], 'STOCK_COUNT', $count->id));
        $role = $this->owner->roles()->sole();
        $role->permissions()->detach(Permission::query()->where('code', 'inventory.count')->sole());
        $this->assertEquals($first, $store->handle($this->owner, $file, 'bound-replay', $this->site->id, InventoryAttachments::STOCK_COUNT_IMAGE));
        $this->assertSame(1, Attachment::count());
        $role->permissions()->detach(Permission::query()->where('code', 'stock.view')->sole());
        $this->expectException(AuthorizationException::class);
        $store->handle($this->owner, $file, 'bound-replay', $this->site->id, InventoryAttachments::STOCK_COUNT_IMAGE);
    }

    public function test_invalid_bytes_dimensions_client_storage_metadata_and_key_conflicts_leave_no_file_or_claim(): void
    {
        $this->authenticateApiDevice($this->owner);
        foreach ([UploadedFile::fake()->image('large.png')->size(3073), UploadedFile::fake()->image('wide.png', 6001, 1),
            UploadedFile::fake()->createWithContent('x.svg', '<svg><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('pretend.png', 'not an image')] as $i => $file) {
            $this->post('/api/v1/waste-images', ['site_id' => $this->site->id, 'image' => $file], ['Accept' => 'application/json', 'Idempotency-Key' => 'invalid-'.$i])->assertUnprocessable();
        }
        foreach (['path', 'disk', 'purpose', 'owner_user_id', 'bound_source_type', 'bound_source_id'] as $field) {
            $this->post('/api/v1/waste-images', ['site_id' => $this->site->id, 'image' => UploadedFile::fake()->image('safe.png'), $field => 'tamper'], ['Accept' => 'application/json', 'Idempotency-Key' => 'field-'.$field])->assertUnprocessable();
        }
        $this->post('/api/v1/waste-images', ['site_id' => $this->site->id, 'image' => UploadedFile::fake()->image('safe.png'), 'request_key' => 'body'], ['Accept' => 'application/json', 'Idempotency-Key' => 'header'])->assertUnprocessable();
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_corrupt_binding_manifest_and_storage_paths_do_not_open_a_private_file(): void
    {
        $image = $this->upload(InventoryAttachments::STOCK_COUNT_IMAGE);
        $count = $this->countWithImages([$image->id]);
        DB::transaction(fn () => app(InventoryAttachments::class)->claim($this->owner, $this->site->id, $image->purpose, [$image->id], 'STOCK_COUNT', $count->id));
        $this->authenticateApiDevice($this->owner);
        $image->update(['path' => 'inventory/stock-count-images/../../private.txt']);
        $this->getJson('/api/v1/stock-count-images/'.$image->id)->assertNotFound();
        $image->update(['path' => 'inventory/stock-count-images/'.$image->id.'.png']);
        Storage::disk('local')->delete($image->path);
        $this->getJson('/api/v1/stock-count-images/'.$image->id)->assertNotFound();
        $other = StockCount::factory()->create();
        $image->update(['bound_source_id' => $other->id]);
        $this->getJson('/api/v1/stock-count-images/'.$image->id)->assertForbidden();
    }

    public function test_failed_persistence_rolls_back_claim_audit_and_file(): void
    {
        $event = 'eloquent.created: '.Attachment::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected image write failure.'));
        try {
            $this->upload(InventoryAttachments::WASTE_IMAGE);
            $this->fail('Upload failure must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected image write failure.', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function upload(string $purpose): Attachment
    {
        $result = app(StoreInventoryImage::class)->handle($this->owner, UploadedFile::fake()->image('evidence.png'), 'image-'.$purpose, $this->site->id, $purpose);

        return Attachment::query()->findOrFail($result['attachment_id']);
    }

    private function countWithImages(array $ids): StockCount
    {
        $shift = Shift::factory()->counting()->create(['site_id' => $this->site->id]);

        return StockCount::factory()->create(['site_id' => $this->site->id, 'shift_id' => $shift->id, 'attachment_ids' => $ids]);
    }

    private function actor(array $permissions, ?Site $site = null): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        foreach (array_unique(['stock.view', 'shifts.view', ...$permissions]) as $code) {
            $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'is_site_scoped' => true]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->attach($role);
        $user->sites()->attach($site ?? $this->site);

        return $user;
    }
}
