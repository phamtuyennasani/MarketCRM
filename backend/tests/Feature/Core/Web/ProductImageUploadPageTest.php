<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Web;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Product;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Core\Catalog\CatalogTestCase;
use Tests\Unit\Shared\FrozenClock;

/** Separate upload command/proof; corrupt fixtures never masquerade as missing commands. */
final class ProductImageUploadPageTest extends CatalogTestCase
{
    private const OPERATION = 'catalog.product-image.store';

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00.123456Z')));
        $this->travelTo(app(Clock::class)->now());
        Queue::fake();
        Storage::fake('local');
        $this->withoutVite();
        $this->manager = $this->actorWith(['catalog.manage']);
    }

    public function test_readonly_prepare_uses_actual_bytes_server_mime_and_size_without_storing_or_claiming_anything(): void
    {
        $source = UploadedFile::fake()->image('actual.png', 12, 12);
        $file = new UploadedFile($source->getRealPath(), 'client-says-text.txt', 'text/plain', null, true);
        $this->assertSame('text/plain', $file->getClientMimeType());
        $this->actingAs($this->manager, 'web');
        $before = $this->counts();
        $prepared = $this->prepareImage($file);
        $this->assertSame(1, $prepared['schema']);
        $this->assertSame($this->manager->id, $prepared['actor_id']);
        $this->assertSame(self::OPERATION, $prepared['operation']);
        $this->assertSame(['sha256' => hash_file('sha256', $file->getRealPath()), 'mime_type' => 'image/png',
            'size' => filesize($file->getRealPath())], $prepared['file']);
        $this->assertSame($this->hash($prepared['file']), $prepared['input_hash']);
        $this->assertSame($before, $this->counts());
        $this->assertSame([], Storage::disk('local')->allFiles());
        foreach (['path', 'disk', 'attachment_id', 'url', 'version', 'posted_at'] as $notPrepared) {
            $this->assertArrayNotHasKey($notPrepared, $prepared);
        }
    }

    public function test_prepare_enforces_source_two_mib_native_image_dimensions_exact_fields_and_current_global_write_permission(): void
    {
        $this->actingAs($this->manager, 'web');
        $image = UploadedFile::fake()->image('small.png', 1, 1);
        $bytes = file_get_contents($image->getRealPath());
        $oversize = UploadedFile::fake()->createWithContent('oversize.png', $bytes.str_repeat("\0", 2097153 - strlen($bytes)));
        $wide = UploadedFile::fake()->image('wide.png', 6001, 1);
        $svg = UploadedFile::fake()->createWithContent('unsafe.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $before = $this->counts();
        foreach ([$oversize, $wide, $svg] as $bad) {
            $this->post('/crm/products/image-intent', ['image' => $bad], ['Accept' => 'application/json'])->assertUnprocessable();
        }
        foreach ([[], ['image' => $image, 'site_id' => (string) Str::uuid()], ['image' => $image, 'mime_type' => 'image/png'],
            ['image' => $image, 'sha256' => str_repeat('0', 64)]] as $bad) {
            $this->post('/crm/products/image-intent', $bad, ['Accept' => 'application/json'])->assertUnprocessable();
        }
        $this->post('/crm/products/image-intent?site_id='.Str::uuid(), ['image' => $image], ['Accept' => 'application/json'])->assertUnprocessable();
        $site = Site::factory()->create();
        foreach (['catalog.view', 'identity.manage', 'stock.view'] as $permission) {
            $this->actingAs($this->actorWith([$permission], [$site]), 'web');
            $this->post('/crm/products/image-intent', ['image' => $image], ['Accept' => 'application/json'])->assertForbidden();
        }
        $this->assertSame($before, $this->counts());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_native_upload_and_readonly_recovery_return_distinct_ack_eight_after_raw_url_proof_without_extra_files(): void
    {
        $this->actingAs($this->manager, 'web');
        $file = UploadedFile::fake()->image('native.png', 12, 12);
        $prepared = $this->prepareImage($file);
        $uploaded = $this->nativeUpload($file, 'original-upload')->assertOk()->json();
        $this->assertUploadAck($uploaded, $prepared);
        $claim = $this->claim('original-upload');
        $raw = $claim->result_payload;
        $this->assertCount(5, $raw);
        $this->assertStringContainsString('/api/v1/attachments/'.$uploaded['attachment_id'], $raw['url']);
        $this->assertStringContainsString('/api/office/v1/attachments/'.$uploaded['attachment_id'], $uploaded['url']);
        $this->assertSame($prepared['input_hash'], $claim->payload_hash);
        $attachment = Attachment::query()->findOrFail($uploaded['attachment_id']);
        $this->assertSame($uploaded['size'], filesize(Storage::disk('local')->path($attachment->path)));
        $before = $this->counts();
        $files = Storage::disk('local')->allFiles();
        $this->recoverImage($prepared, 'original-upload')->assertOk()->assertExactJson($uploaded);
        $this->nativeUpload($file, 'original-upload')->assertOk()->assertExactJson($uploaded);
        $this->assertSame($before, $this->counts());
        $this->assertSame($files, Storage::disk('local')->allFiles());
        $this->assertSame($raw, $claim->fresh()->result_payload);
        $this->assertSame(0, Product::query()->count());
        $this->get($uploaded['url'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_missing_pending_conflict_and_corrupt_posted_results_have_distinct_readonly_states(): void
    {
        $this->actingAs($this->manager, 'web');
        $prepared = $this->prepareImage(UploadedFile::fake()->image('states.png', 12, 12));
        $this->recoverImage($prepared, 'absent')->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
        $pending = RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'pending-image',
            'actor_user_id' => $this->manager->id, 'site_id' => null, 'payload_hash' => $prepared['input_hash']]);
        $before = $this->counts();
        $this->recoverImage($prepared, 'pending-image')->assertStatus(202)->assertExactJson(['operation' => self::OPERATION,
            'request_key' => 'pending-image', 'site_id' => null, 'status' => 'PROCESSING']);
        $different = $prepared;
        $different['file']['sha256'] = str_repeat('0', 64);
        $different['input_hash'] = $this->hash($different['file']);
        $this->recoverImage($different, 'pending-image')->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->getJson($this->lookupUrl($prepared, 'pending-image', ['expected_input_hash' => str_repeat('0', 64)]))->assertUnprocessable();
        foreach ([['site_id' => (string) Str::uuid()], ['product_id' => (string) Str::uuid()], ['expected_size' => '1.5'],
            ['expected_size' => 0], ['expected_size' => 2097153], ['expected_mime_type' => 'text/plain']] as $bad) {
            $this->getJson($this->lookupUrl($prepared, 'pending-image', $bad))->assertUnprocessable();
        }
        $other = $this->actorWith(['catalog.manage']);
        $this->actingAs($other, 'web');
        $this->recoverImage($prepared, 'pending-image')->assertNotFound();
        $this->actingAs($this->manager, 'web');
        // A partially populated owned claim is unproven, never retry-safe404.
        $pending->forceFill(['result_reference' => (string) Str::uuid()])->save();
        $this->recoverImage($prepared, 'pending-image')->assertUnprocessable()->assertJsonPath('code', 'PRODUCT_IMAGE_RESULT_UNPROVEN');
        $pending->forceFill(['posted_at' => app(Clock::class)->now(), 'result_payload' => []])->save();
        $this->recoverImage($prepared, 'pending-image')->assertUnprocessable()->assertJsonPath('code', 'PRODUCT_IMAGE_RESULT_UNPROVEN');
        $this->assertSame($before, $this->counts());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_current_native_image_policy_controls_unlinked_and_linked_recovery_after_manage_loss_and_remove_keeps_history(): void
    {
        $this->actingAs($this->manager, 'web');
        $file = UploadedFile::fake()->image('policy.png', 12, 12);
        $prepared = $this->prepareImage($file);
        $uploaded = $this->nativeUpload($file, 'policy-upload')->assertOk()->json();
        $raw = $this->claim('policy-upload')->result_payload;
        $site = Site::factory()->create(['is_active' => false]);
        $this->manager->sites()->attach($site);
        $role = $this->manager->roles()->sole();
        $manage = Permission::query()->where('code', 'catalog.manage')->sole();
        $view = Permission::query()->firstOrCreate(['code' => 'catalog.view'], ['name' => 'Xem danh mục', 'is_site_scoped' => true]);
        $role->permissions()->sync([$view->id]);
        $this->recoverImage($prepared, 'policy-upload')->assertForbidden();
        $role->permissions()->sync([$manage->id, $view->id]);
        $linked = app(SaveCatalogEntry::class)->handle($this->manager, CatalogKind::Products,
            $this->productBody($uploaded['attachment_id']), 'link-upload');
        $role->permissions()->sync([$view->id]);
        $before = $this->counts();
        $this->recoverImage($prepared, 'policy-upload')->assertOk()->assertExactJson($uploaded);
        $this->assertSame($before, $this->counts());
        $this->manager->sites()->detach();
        $this->recoverImage($prepared, 'policy-upload')->assertForbidden();
        $this->manager->sites()->attach($site);
        $otherManager = $this->actorWith(['catalog.manage']);
        app(SaveCatalogEntry::class)->handle($otherManager, CatalogKind::Products,
            [...$this->productBody(null), 'version' => 1], 'remove-upload-link', $linked['document_id']);
        $this->recoverImage($prepared, 'policy-upload')->assertForbidden();
        $role->permissions()->sync([$manage->id, $view->id]);
        $this->recoverImage($prepared, 'policy-upload')->assertOk()->assertExactJson($uploaded);
        $attachment = Attachment::query()->findOrFail($uploaded['attachment_id']);
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertSame($raw, $this->claim('policy-upload')->result_payload);
        $this->assertSame(1, Attachment::query()->count());
        $this->assertSame(2, AuditLog::query()->where('operation', self::OPERATION)->where('request_key', 'policy-upload')->count());
        $this->assertNull(Product::query()->findOrFail($linked['document_id'])->image_attachment_id);
    }

    public function test_corrupt_private_bytes_metadata_path_original_result_and_audits_are_unproven_without_private_json(): void
    {
        $this->actingAs($this->manager, 'web');
        $file = UploadedFile::fake()->image('forensic.png', 12, 12);
        $prepared = $this->prepareImage($file);
        $uploaded = $this->nativeUpload($file, 'forensic-upload')->assertOk()->json();
        $attachment = Attachment::query()->findOrFail($uploaded['attachment_id']);
        $originalMetadata = $attachment->only(['owner_user_id', 'site_id', 'purpose', 'disk', 'path', 'mime_type', 'size']);
        $bytes = Storage::disk('local')->get($attachment->path);
        Storage::disk('local')->delete($attachment->path);
        $this->assertUnproven($prepared, 'forensic-upload', $attachment->path);
        Storage::disk('local')->put($attachment->path, substr($bytes, 0, -1).($bytes[-1] === 'x' ? 'y' : 'x'));
        $this->assertUnproven($prepared, 'forensic-upload', $attachment->path);
        Storage::disk('local')->put($attachment->path, $bytes.'x');
        $this->assertUnproven($prepared, 'forensic-upload', $attachment->path);
        Storage::disk('local')->put($attachment->path, $bytes);
        $otherPath = 'catalog/'.Str::uuid().'.png';
        Storage::disk('local')->put($otherPath, $bytes);
        $otherOwner = $this->actorWith(['catalog.manage']);
        foreach ([['path' => $otherPath], ['path' => '../outside.png'], ['owner_user_id' => $otherOwner->id],
            ['purpose' => 'OTHER_IMAGE'], ['disk' => 'public'], ['mime_type' => 'image/jpeg'], ['size' => strlen($bytes) + 1]] as $tamper) {
            $attachment->forceFill([...$originalMetadata, ...$tamper])->save();
            $this->assertUnproven($prepared, 'forensic-upload', $otherPath);
        }
        $attachment->forceFill($originalMetadata)->save();
        $claim = $this->claim('forensic-upload');
        $raw = $claim->result_payload;
        foreach ([['size' => (string) $raw['size']], ['version' => 1], ['status' => 'POSTED'], ['attachment_id' => (string) Str::uuid()],
            ['url' => $uploaded['url']], ['url' => 'https://example.invalid/api/v1/attachments/'.Str::uuid()]] as $tamper) {
            $claim->forceFill(['result_payload' => [...$raw, ...$tamper]])->save();
            $this->assertUnproven($prepared, 'forensic-upload', $attachment->path);
        }
        $claim->forceFill(['result_payload' => $raw])->save();
        $saved = AuditLog::query()->where('request_key', 'forensic-upload')->where('action', 'catalog.product-image.stored')->sole();
        $savedData = $saved->after_data;
        $saved->forceFill(['after_data' => [...$savedData, 'extra' => true]])->save();
        $this->assertUnproven($prepared, 'forensic-upload', $attachment->path);
        $saved->forceFill(['after_data' => $savedData, 'before_data' => ['unexpected' => true]])->save();
        $this->assertUnproven($prepared, 'forensic-upload', $attachment->path);
        $saved->forceFill(['before_data' => []])->save();
        $extra = $saved->replicate();
        $extra->id = (string) Str::uuid();
        $extra->save();
        $this->assertUnproven($prepared, 'forensic-upload', $attachment->path);
        $extra->delete();
        $this->recoverImage($prepared, 'forensic-upload')->assertOk()->assertExactJson($uploaded);
        $this->assertSame($raw, $claim->fresh()->result_payload);
    }

    public function test_unequal_inclusive_audit_clock_and_final_primary_scope_and_attachment_rechecks_are_authoritative(): void
    {
        app()->instance(Clock::class, new class implements Clock
        {
            private DateTimeImmutable $instant;

            public function __construct()
            {
                $this->instant = new DateTimeImmutable('2026-12-07T08:00:00.123456Z');
            }

            public function now(): DateTimeImmutable
            {
                $current = $this->instant;
                $this->instant = $current->modify('+1 microsecond');

                return $current;
            }
        });
        $this->actingAs($this->manager, 'web');
        $file = UploadedFile::fake()->image('clock.png', 12, 12);
        $prepared = $this->prepareImage($file);
        $uploaded = $this->nativeUpload($file, 'clock-upload')->assertOk()->json();
        $saved = AuditLog::query()->where('request_key', 'clock-upload')->where('action', 'catalog.product-image.stored')->sole();
        $claim = $this->claim('clock-upload');
        $done = AuditLog::query()->where('request_key', 'clock-upload')->where('action', 'command.completed')->sole();
        $this->assertTrue($saved->recorded_at < $claim->posted_at);
        $this->assertTrue($claim->posted_at < $done->recorded_at);
        $this->recoverImage($prepared, 'clock-upload')->assertOk()->assertExactJson($uploaded);
        $savedAt = $saved->recorded_at;
        $saved->forceFill(['recorded_at' => $claim->posted_at->modify('+1 second')])->save();
        $this->assertUnproven($prepared, 'clock-upload');
        $saved->forceFill(['recorded_at' => $savedAt])->save();
        $doneAt = $done->recorded_at;
        $done->forceFill(['recorded_at' => $claim->posted_at->modify('-1 second')])->save();
        $this->assertUnproven($prepared, 'clock-upload');
        $done->forceFill(['recorded_at' => $doneAt])->save();

        $mutated = false;
        DB::listen(function (QueryExecuted $q) use (&$mutated, $uploaded): void {
            if (! $mutated && $q->connectionName === 'mysql_report' && str_contains($q->sql, 'attachments')) {
                $mutated = true;
                Attachment::query()->whereKey($uploaded['attachment_id'])->update(['mime_type' => 'image/jpeg']);
            }
        });
        $this->assertUnproven($prepared, 'clock-upload');
        $this->assertTrue($mutated);
        Attachment::query()->whereKey($uploaded['attachment_id'])->update(['mime_type' => 'image/png']);
        $revoked = false;
        $manager = $this->manager;
        DB::listen(function (QueryExecuted $q) use (&$revoked, $manager): void {
            if (! $revoked && $q->connectionName === 'mysql_report' && str_contains($q->sql, 'request_results')) {
                $revoked = true;
                $manager->roles()->sole()->permissions()->detach();
            }
        });
        $this->recoverImage($prepared, 'clock-upload')->assertForbidden()->assertJsonMissingPath('url');
        $this->assertTrue($revoked);
    }

    /** @return array<string,mixed> */
    private function prepareImage(UploadedFile $file): array
    {
        return $this->post('/crm/products/image-intent', ['image' => $file], ['Accept' => 'application/json'])->assertOk()->json();
    }

    private function nativeUpload(UploadedFile $file, string $key): TestResponse
    {
        return $this->post('/api/office/v1/attachments', ['image' => $file], ['Accept' => 'application/json', 'Idempotency-Key' => $key]);
    }

    /** @param array<string,mixed> $prepared @param array<string,mixed> $extra */
    private function lookupUrl(array $prepared, string $key, array $extra = []): string
    {
        return '/crm/products/image-result?'.http_build_query(['request_key' => $key, 'expected_input_hash' => $prepared['input_hash'],
            'expected_sha256' => $prepared['file']['sha256'], 'expected_mime_type' => $prepared['file']['mime_type'],
            'expected_size' => $prepared['file']['size'], ...$extra]);
    }

    /** @param array<string,mixed> $prepared */
    private function recoverImage(array $prepared, string $key): TestResponse
    {
        return $this->getJson($this->lookupUrl($prepared, $key));
    }

    /** @param array<string,mixed> $prepared */
    private function assertUnproven(array $prepared, string $key, ?string $privatePath = null): void
    {
        $response = $this->recoverImage($prepared, $key)->assertUnprocessable()->assertJsonPath('code', 'PRODUCT_IMAGE_RESULT_UNPROVEN');
        foreach (['url', 'path', 'disk', 'attachment_id', 'document_id'] as $hidden) {
            $response->assertJsonMissingPath($hidden);
        }
        if ($privatePath !== null) {
            $response->assertDontSee($privatePath);
        }
    }

    /** @param array<string,mixed> $ack @param array<string,mixed> $prepared */
    private function assertUploadAck(array $ack, array $prepared): void
    {
        $this->assertEqualsCanonicalizing(['document_id', 'attachment_id', 'mime_type', 'size', 'url', 'operation', 'request_key', 'site_id'], array_keys($ack));
        $this->assertSame($ack['document_id'], $ack['attachment_id']);
        $this->assertSame($prepared['file']['mime_type'], $ack['mime_type']);
        $this->assertSame($prepared['file']['size'], $ack['size']);
        $this->assertSame(self::OPERATION, $ack['operation']);
        $this->assertNull($ack['site_id']);
        foreach (['version', 'status', 'posted_at', 'entry', 'path', 'disk'] as $notUpload) {
            $this->assertArrayNotHasKey($notUpload, $ack);
        }
    }

    private function claim(string $key): RequestResult
    {
        return RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $key)->sole();
    }

    /** @param array<string,mixed> $file */
    private function hash(array $file): string
    {
        return app(CanonicalPayload::class)->hash(['site_id' => null, 'payload' => $file]);
    }

    /** @return array<string,mixed> */
    private function productBody(?string $image): array
    {
        return ['code' => 'IMAGE-ST020', 'name' => 'Sản phẩm có ảnh', 'category' => 'Rau củ',
            'image_attachment_id' => $image, 'unit' => 'kg', 'is_active' => true];
    }

    /** @return array<string,int> */
    private function counts(): array
    {
        $counts = [];
        foreach (['products', 'attachments', 'request_results', 'audit_logs', 'stock_events', 'stock_movements', 'stock_balances',
            'lots', 'lot_cost_versions', 'customer_site_accounts', 'receivable_entries', 'cash_events'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}
