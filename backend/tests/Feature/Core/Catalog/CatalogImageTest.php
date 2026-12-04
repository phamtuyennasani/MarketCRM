<?php

namespace Tests\Feature\Core\Catalog;

use App\Models\Attachment;
use App\Models\Product;
use App\Models\RequestResult;
use App\Models\Site;
use App\Modules\Catalog\StoreProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CatalogImageTest extends CatalogTestCase
{
    public function test_private_image_upload_replays_once_and_current_product_site_permission_controls_reads(): void
    {
        Storage::fake('local');
        $manager = $this->actorWith(['catalog.manage']);
        $siteA = Site::factory()->create();
        $siteB = Site::factory()->create();
        $staff = $this->actorWith(['catalog.view'], [$siteA]);
        $image = UploadedFile::fake()->image('su-su.png', 100, 100);
        $this->authenticateApiDevice($manager);
        $input = ['request_key' => 'image-once', 'image' => $image];
        $response = $this->post('/api/v1/attachments', $input, ['Accept' => 'application/json'])->assertOk()
            ->assertJsonMissingPath('path')->assertJsonMissingPath('disk');
        $id = $response->json('attachment_id');
        $this->post('/api/v1/attachments', $input, ['Accept' => 'application/json'])->assertOk()->assertJsonPath('attachment_id', $id);
        $this->assertSame(1, Attachment::count());
        $this->assertCount(1, Storage::disk('local')->allFiles('catalog'));
        $this->get('/api/v1/attachments/'.$id, ['Accept' => 'application/json'])->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->authenticateApiDevice($staff);
        $this->getJson('/api/v1/attachments/'.$id.'?site_id='.$siteA->id)->assertForbidden();
        $this->authenticateApiDevice($manager);
        $this->postJson('/api/v1/products', ['request_key' => 'image-product', 'code' => 'IMG1', 'name' => 'Sản phẩm có ảnh', 'image_attachment_id' => $id])->assertOk()
            ->assertJsonPath('entry.image_attachment_id', $id)->assertJsonMissingPath('entry.path');

        $this->authenticateApiDevice($staff);
        $this->get('/api/v1/attachments/'.$id.'?site_id='.$siteA->id, ['Accept' => 'application/json'])->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v1/attachments/'.$id.'?site_id='.$siteB->id)->assertForbidden();
        $staff->sites()->detach($siteA);
        $this->getJson('/api/v1/attachments/'.$id.'?site_id='.$siteA->id)->assertForbidden();
    }

    public function test_web_image_route_uses_explicit_scope_and_current_permissions_without_global_selection(): void
    {
        Storage::fake('local');
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $staff = $this->actorWith(['catalog.view'], [$site]);
        $image = Attachment::factory()->create();
        Storage::disk('local')->put($image->path, 'private-image-bytes');
        Product::factory()->create(['image_attachment_id' => $image->id]);
        $this->actingAs($staff)->withSession(['crm.site_id' => $other->id]);
        $this->get('/crm/attachments/'.$image->id)->assertOk()->assertStreamedContent('private-image-bytes');
        $this->get('/crm/attachments/'.$image->id.'?site_id='.$other->id)->assertForbidden();
        $this->get('/crm/attachments/'.$image->id.'?site_id='.$site->id)->assertOk();
        $staff->sites()->detach($site);
        $this->get('/crm/attachments/'.$image->id)->assertForbidden();
    }

    public function test_upload_rejects_oversize_svg_and_staff_write_without_creating_private_files(): void
    {
        Storage::fake('local');
        $manager = $this->actorWith(['catalog.manage']);
        $this->authenticateApiDevice($manager);
        $this->post('/api/v1/attachments', ['request_key' => 'too-big', 'image' => UploadedFile::fake()->image('large.png')->size(3073)], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post('/api/v1/attachments', ['request_key' => 'svg', 'image' => UploadedFile::fake()->createWithContent('unsafe.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')], ['Accept' => 'application/json'])->assertUnprocessable();
        $site = Site::factory()->create();
        $this->authenticateApiDevice($this->actorWith(['catalog.view'], [$site]));
        $this->post('/api/v1/attachments', ['request_key' => 'staff-upload', 'image' => UploadedFile::fake()->image('staff.png')], ['Accept' => 'application/json'])->assertForbidden();
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, RequestResult::count());
        $this->assertSame([], Storage::disk('local')->allFiles('catalog'));
    }

    public function test_foreign_unattached_image_cannot_be_read_or_attached_even_by_another_catalog_manager(): void
    {
        Storage::fake('local');
        $owner = $this->actorWith(['catalog.manage']);
        $other = $this->actorWith(['catalog.manage']);
        $attachment = Attachment::factory()->create(['owner_user_id' => $owner->id]);
        Storage::disk('local')->put($attachment->path, 'private');
        $this->authenticateApiDevice($other);
        $this->getJson('/api/v1/attachments/'.$attachment->id)->assertForbidden();
        $this->postJson('/api/v1/products', ['request_key' => 'foreign-image', 'code' => 'FOREIGN', 'name' => 'Không được gắn', 'image_attachment_id' => $attachment->id])->assertUnprocessable();
        $this->assertSame(0, Product::count());
    }

    public function test_failed_image_database_write_removes_uncommitted_private_file_and_request_claim(): void
    {
        Storage::fake('local');
        $manager = $this->actorWith(['catalog.manage']);
        $event = 'eloquent.created: '.Attachment::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected attachment failure.'));
        try {
            app(StoreProductImage::class)->handle($manager, UploadedFile::fake()->image('rollback.png'), 'rollback-image');
            $this->fail('Image failure must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected attachment failure.', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, RequestResult::count());
        $this->assertSame([], Storage::disk('local')->allFiles('catalog'));
    }
}
