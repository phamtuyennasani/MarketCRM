<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Shared;

use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Errors\CommandRetryExhausted;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use App\Support\Errors\RequestKeyConflict;
use App\Support\Http\ApiResponse;
use App\Support\Http\PageParameters;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase as FoundationTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;

class HttpContractTest extends FoundationTestCase
{
    public function test_command_preserves_decimal_strings_and_server_context_overrides_result_metadata(): void
    {
        $context = new CommandContext(
            '8e31fa26-5210-482d-9b94-a263ed89e2b8',
            'sale.post',
            'sale-request-01',
            '23dfa574-5cdf-4af3-b3fc-1b16376b2903',
        );
        Route::post('/api/v1/_contract/command', fn () => ApiResponse::command($context, [
            'document_id' => '9a02b04e-6924-41b3-b824-90d28d7e7645',
            'status' => 'POSTED',
            'shift_id' => '3adb50bd-9cf0-496c-8df4-a0c886e14479',
            'business_period_id' => '0e07ae42-e585-49c5-bf93-031eae0cb2bb',
            'posted_at' => '2026-12-02T01:02:03.456789Z',
            'amount' => '38',
            'quantity_kg' => '1.250',
            'operation' => 'untrusted.operation',
            'request_key' => 'untrusted-key',
            'site_id' => 'untrusted-site',
        ]));

        $response = $this->postJson('/api/v1/_contract/command')->assertOk()->assertExactJson([
            'document_id' => '9a02b04e-6924-41b3-b824-90d28d7e7645',
            'status' => 'POSTED',
            'shift_id' => '3adb50bd-9cf0-496c-8df4-a0c886e14479',
            'business_period_id' => '0e07ae42-e585-49c5-bf93-031eae0cb2bb',
            'posted_at' => '2026-12-02T01:02:03.456789Z',
            'amount' => '38',
            'quantity_kg' => '1.250',
            'operation' => 'sale.post',
            'request_key' => 'sale-request-01',
            'site_id' => '23dfa574-5cdf-4af3-b3fc-1b16376b2903',
        ]);
        $this->assertTrue(Str::isUuid($response->headers->get('X-Request-ID')));
    }

    public function test_domain_conflict_has_safe_vietnamese_message_details_and_server_request_id(): void
    {
        Route::post('/api/v1/_contract/conflict', fn () => throw new DomainError(
            'BALANCE_CHANGED',
            'Tồn kho đã thay đổi. Vui lòng xác nhận lại.',
            409,
            ['version' => 7, 'preview' => ['quantity_kg' => '12.350']],
        ));

        $response = $this->postJson('/api/v1/_contract/conflict', [], ['X-Request-ID' => 'untrusted-request-id'])
            ->assertConflict()
            ->assertJsonPath('code', 'BALANCE_CHANGED')
            ->assertJsonPath('message', 'Tồn kho đã thay đổi. Vui lòng xác nhận lại.')
            ->assertJsonPath('details', ['version' => 7, 'preview' => ['quantity_kg' => '12.350']]);
        $this->assertErrorRequestId($response);
    }

    public function test_request_in_progress_keeps_lookup_fields_and_retry_header(): void
    {
        Route::post('/api/v1/_contract/in-progress', fn () => throw new RequestInProgress('sale.post', 'same-request-key'));

        $response = $this->postJson('/api/v1/_contract/in-progress')
            ->assertStatus(202)
            ->assertHeader('Retry-After', '1')
            ->assertJsonPath('code', 'REQUEST_IN_PROGRESS')
            ->assertJsonPath('operation', 'sale.post')
            ->assertJsonPath('request_key', 'same-request-key')
            ->assertJsonPath('retry_after', 1)
            ->assertJsonPath('details', ['operation' => 'sale.post', 'request_key' => 'same-request-key', 'retry_after' => 1]);
        $this->assertErrorRequestId($response);
    }

    public function test_request_key_conflict_and_retry_exhaustion_keep_distinct_status_and_codes(): void
    {
        Route::post('/api/v1/_contract/key-conflict', fn () => throw new RequestKeyConflict);
        Route::post('/api/v1/_contract/busy', fn () => throw new CommandRetryExhausted);

        $conflict = $this->postJson('/api/v1/_contract/key-conflict')
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $busy = $this->postJson('/api/v1/_contract/busy')
            ->assertStatus(503)->assertJsonPath('code', 'COMMAND_RETRY_EXHAUSTED');
        $this->assertErrorRequestId($conflict);
        $this->assertErrorRequestId($busy);
    }

    public function test_validation_authentication_authorization_and_not_found_use_one_error_envelope(): void
    {
        Route::post('/api/v1/_contract/invalid', fn () => throw ValidationException::withMessages([
            'quantity_kg' => ['Khối lượng phải lớn hơn 0.'],
        ]));
        Route::get('/api/v1/_contract/login-required', fn () => throw new AuthenticationException('private-auth-detail'));
        Route::get('/api/v1/_contract/forbidden', fn () => throw new AuthorizationException('private-permission-detail'));

        $validation = $this->postJson('/api/v1/_contract/invalid')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('details.errors.quantity_kg', ['Khối lượng phải lớn hơn 0.']);
        $unauthenticated = $this->getJson('/api/v1/_contract/login-required')
            ->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED')
            ->assertDontSee('private-auth-detail');
        $forbidden = $this->getJson('/api/v1/_contract/forbidden')
            ->assertForbidden()->assertJsonPath('code', 'FORBIDDEN')
            ->assertDontSee('private-permission-detail');
        $missing = $this->getJson('/api/v1/_contract/does-not-exist')
            ->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');

        foreach ([$validation, $unauthenticated, $forbidden, $missing] as $response) {
            $this->assertErrorRequestId($response);
        }
    }

    public function test_rate_limit_preserves_retry_after_without_exposing_exception_text(): void
    {
        Route::post('/api/v1/_contract/limited', fn () => throw new HttpException(429, 'private-throttle-details', null, ['Retry-After' => '17']));

        $response = $this->postJson('/api/v1/_contract/limited')
            ->assertStatus(429)->assertHeader('Retry-After', '17')
            ->assertJsonPath('code', 'RATE_LIMITED')
            ->assertDontSee('private-throttle-details');
        $this->assertErrorRequestId($response);
    }

    public function test_unexpected_database_error_does_not_expose_sql_bindings_or_stack_even_in_debug(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/v1/_contract/database-failure', fn () => throw new QueryException(
            'mysql',
            'select private_column from private_table where token = ?',
            ['private-binding'],
            new PDOException('private-database-detail'),
        ));

        $response = $this->getJson('/api/v1/_contract/database-failure')
            ->assertStatus(500)->assertJsonPath('code', 'INTERNAL_SERVER_ERROR');
        foreach (['private_column', 'private_table', 'private-binding', 'private-database-detail', 'QueryException', 'trace', 'exception', base_path()] as $privateValue) {
            $response->assertDontSee($privateValue);
        }
        $this->assertErrorRequestId($response);
    }

    public function test_json_negotiation_covers_web_json_requests_and_preserves_normal_web_errors(): void
    {
        Route::get('/_contract/forbidden', fn () => throw new AuthorizationException('private-permission-detail'));

        $this->getJson('/_contract/forbidden')
            ->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->get('/_contract/forbidden')->assertForbidden()->assertHeader('Content-Type', 'text/html; charset=utf-8');
    }

    public function test_api_error_envelope_does_not_depend_on_accept_header(): void
    {
        $response = $this->get('/api/v1/_contract/missing-with-html-accept', ['Accept' => 'text/html'])
            ->assertNotFound()->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('code', 'NOT_FOUND');
        $this->assertErrorRequestId($response);
    }

    public function test_paginated_response_uses_authorized_filters_utc_microseconds_and_report_flags(): void
    {
        Route::get('/api/v1/_contract/report', fn (Request $request) => ApiResponse::paginated(
            data: [4 => ['quantity_kg' => '12.350'], 9 => ['quantity_kg' => '0.000']],
            total: 41,
            parameters: PageParameters::fromRequest($request),
            filters: ['site_id' => 'authorized-site', 'include_transit' => true],
            asOf: new DateTimeImmutable('2026-12-02T08:09:10.123456+07:00'),
            permissions: ['view_costs' => false],
            complete: false,
        ));

        $this->getJson('/api/v1/_contract/report?page=2&per_page=20&site_id=untrusted-site')->assertOk()->assertExactJson([
            'data' => [['quantity_kg' => '12.350'], ['quantity_kg' => '0.000']],
            'pagination' => ['page' => 2, 'per_page' => 20, 'total' => 41, 'last_page' => 3],
            'filters' => ['site_id' => 'authorized-site', 'include_transit' => true],
            'as_of' => '2026-12-02T01:09:10.123456Z',
            'permissions' => ['view_costs' => false],
            'complete' => false,
        ]);
    }

    public function test_empty_page_uses_defaults_and_injected_clock_without_optional_flags(): void
    {
        $this->app->instance(Clock::class, new class implements Clock
        {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-02T01:02:03.987654+00:00');
            }
        });
        Route::get('/api/v1/_contract/empty', fn (Request $request) => ApiResponse::paginated([], 0, PageParameters::fromRequest($request)));

        $this->getJson('/api/v1/_contract/empty')->assertOk()->assertExactJson([
            'data' => [],
            'pagination' => ['page' => 1, 'per_page' => 25, 'total' => 0, 'last_page' => 1],
            'filters' => [],
            'as_of' => '2026-12-02T01:02:03.987654Z',
        ]);
    }

    #[DataProvider('invalidPagination')]
    public function test_pagination_rejects_invalid_values_instead_of_coercing_them(array $input, string $field): void
    {
        Route::get('/api/v1/_contract/invalid-page', fn () => PageParameters::fromArray($input));

        $response = $this->getJson('/api/v1/_contract/invalid-page')
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['details' => ['errors' => [$field]]]);
        $this->assertErrorRequestId($response);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidPagination(): array
    {
        return [
            'page zero' => [['page' => 0], 'page'],
            'page negative' => [['page' => -1], 'page'],
            'page float' => [['page' => 1.5], 'page'],
            'page integral float' => [['page' => 1.0], 'page'],
            'page boolean' => [['page' => true], 'page'],
            'page exponent' => [['page' => '1e2'], 'page'],
            'page null' => [['page' => null], 'page'],
            'page array' => [['page' => ['1']], 'page'],
            'page overflow' => [['page' => '9999999999999999999999999999'], 'page'],
            'per page zero' => [['per_page' => 0], 'per_page'],
            'per page over maximum' => [['per_page' => 101], 'per_page'],
            'per page float' => [['per_page' => 25.5], 'per_page'],
            'per page boolean' => [['per_page' => false], 'per_page'],
        ];
    }

    public function test_pagination_accepts_maximum_page_size_from_query_strings(): void
    {
        Route::get('/api/v1/_contract/max-page', fn (Request $request) => ApiResponse::paginated(
            [],
            200,
            PageParameters::fromRequest($request),
            asOf: new DateTimeImmutable('2026-12-02T00:00:00Z'),
        ));

        $this->getJson('/api/v1/_contract/max-page?page=2&per_page=100')->assertOk()
            ->assertJsonPath('pagination', ['page' => 2, 'per_page' => 100, 'total' => 200, 'last_page' => 2]);
    }

    public function test_health_response_stays_minimal(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    private function assertErrorRequestId(TestResponse $response): void
    {
        $response->assertJsonStructure(['code', 'message', 'details', 'request_id']);
        $this->assertTrue(Str::isUuid($response->json('request_id')));
        $response->assertHeader('X-Request-ID', $response->json('request_id'));
    }
}
