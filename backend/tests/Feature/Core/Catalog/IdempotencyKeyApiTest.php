<?php

namespace Tests\Feature\Core\Catalog;

use App\Models\Attachment;
use App\Models\Product;
use App\Models\RequestResult;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class IdempotencyKeyApiTest extends CatalogTestCase
{
    public function test_header_only_catalog_write_and_body_transport_replay_share_the_same_command(): void
    {
        $this->authenticateApiDevice($this->actorWith(['catalog.manage']));
        $input = ['code' => 'HEADER-P1', 'name' => 'Sản phẩm từ header'];
        $first = $this->postJson('/api/v1/products', $input, ['Idempotency-Key' => 'catalog-header-key'])->assertOk()
            ->assertJsonPath('request_key', 'catalog-header-key')->json();
        $this->postJson('/api/v1/products', [...$input, 'request_key' => 'catalog-header-key'])->assertOk()->assertExactJson($first);
        $this->postJson('/api/v1/products', [...$input, 'request_key' => 'catalog-header-key'], ['Idempotency-Key' => 'catalog-header-key'])->assertOk()->assertExactJson($first);
        $updated = ['code' => 'HEADER-P1', 'name' => 'Đã sửa qua header', 'version' => 1];
        $this->putJson('/api/v1/products/'.$first['document_id'], $updated, ['Idempotency-Key' => 'catalog-header-update'])->assertOk()->assertJsonPath('version', 2);
        $this->putJson('/api/v1/products/'.$first['document_id'], [...$updated, 'request_key' => 'catalog-header-update'])->assertOk()->assertJsonPath('version', 2);
        $this->assertSame(1, Product::count());
        $this->assertSame(2, Product::sole()->version);
        $this->assertSame(2, RequestResult::count());
    }

    public function test_invalid_or_conflicting_catalog_keys_are_422_before_any_command_is_claimed(): void
    {
        $this->authenticateApiDevice($this->actorWith(['catalog.manage']));
        $input = ['code' => 'INVALID-KEY', 'name' => 'Không được tạo'];
        $cases = [
            'missing' => [[], []],
            'body array' => [['request_key' => ['one']], []],
            'body empty' => [['request_key' => ''], []],
            'body surrounding whitespace' => [['request_key' => ' key '], []],
            'body interior whitespace' => [['request_key' => 'key value'], []],
            'body non ASCII' => [['request_key' => 'mã-yêu-cầu'], []],
            'body too long' => [['request_key' => str_repeat('a', 129)], []],
            'body boolean' => [['request_key' => true], []],
            'body number' => [['request_key' => 123], []],
            'body null' => [['request_key' => null], []],
            'header empty' => [[], ['Idempotency-Key' => '']],
            'header surrounding whitespace' => [[], ['Idempotency-Key' => ' key ']],
            'header interior whitespace' => [[], ['Idempotency-Key' => 'key value']],
            'header non ASCII' => [[], ['Idempotency-Key' => 'mã-yêu-cầu']],
            'header too long' => [[], ['Idempotency-Key' => str_repeat('a', 129)]],
            'multiple header values' => [[], ['Idempotency-Key' => ['one', 'two']]],
            'valid header cannot override invalid body' => [['request_key' => ['one']], ['Idempotency-Key' => 'valid-header']],
            'valid header cannot override blank body' => [['request_key' => ''], ['Idempotency-Key' => 'valid-header']],
            'valid body cannot override invalid header' => [['request_key' => 'valid-body'], ['Idempotency-Key' => '']],
            'different valid transports' => [['request_key' => 'body-key'], ['Idempotency-Key' => 'header-key']],
        ];
        foreach ($cases as [$body, $headers]) {
            $this->postJson('/api/v1/products', [...$input, ...$body], $headers)->assertUnprocessable()
                ->assertJsonPath('code', 'VALIDATION_ERROR')->assertJsonStructure(['details' => ['errors' => ['request_key']]]);
        }
        $this->postJson('/api/v1/products?request_key=query-only', $input)->assertUnprocessable()
            ->assertJsonStructure(['details' => ['errors' => ['request_key']]]);
        $this->assertSame(0, Product::count());
        $this->assertSame(0, RequestResult::count());
    }

    public function test_header_only_multipart_attachment_replay_and_conflicting_keys_never_duplicate_private_files(): void
    {
        Storage::fake('local');
        $this->authenticateApiDevice($this->actorWith(['catalog.manage']));
        $image = UploadedFile::fake()->image('header.png');
        $headers = ['Accept' => 'application/json', 'Idempotency-Key' => 'attachment-header-key'];
        $first = $this->post('/api/v1/attachments', ['image' => $image], $headers)->assertOk()->assertJsonPath('request_key', 'attachment-header-key')->json();
        $this->post('/api/v1/attachments', ['image' => $image, 'request_key' => 'attachment-header-key'], ['Accept' => 'application/json'])->assertOk()->assertExactJson($first);
        $this->post('/api/v1/attachments', ['image' => $image, 'request_key' => 'attachment-header-key'], $headers)->assertOk()->assertExactJson($first);
        foreach (['another-key', ['bad-array'], ' attachment-header-key '] as $invalidBody) {
            $this->post('/api/v1/attachments', ['image' => $image, 'request_key' => $invalidBody], $headers)->assertUnprocessable()
                ->assertJsonStructure(['details' => ['errors' => ['request_key']]]);
        }
        $this->assertSame(1, Attachment::count());
        $this->assertSame(1, RequestResult::count());
        $this->assertCount(1, Storage::disk('local')->allFiles('catalog'));
    }
}
