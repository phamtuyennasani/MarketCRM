<?php

namespace Tests\Feature\Core\Bootstrap;

use Illuminate\Support\Str;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_api_health_is_public_and_exposes_only_status_and_request_id(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()->assertExactJson(['status' => 'ok']);
        $this->assertTrue(Str::isUuid($response->headers->get('X-Request-ID')));
        $this->assertStringNotContainsString(base_path(), $response->getContent());
    }

    public function test_request_id_is_generated_by_server_instead_of_echoing_untrusted_input(): void
    {
        $response = $this->withHeader('X-Request-ID', 'untrusted-value')->getJson('/api/v1/health');

        $response->assertOk();
        $this->assertTrue(Str::isUuid($response->headers->get('X-Request-ID')));
        $this->assertNotSame('untrusted-value', $response->headers->get('X-Request-ID'));
    }

    public function test_health_path_has_no_duplicate_api_prefix(): void
    {
        $this->getJson('/api/api/v1/health')->assertNotFound();
        $this->get('/up')->assertOk();
    }
}
