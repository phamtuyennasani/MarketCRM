<?php

declare(strict_types=1);

namespace Tests\Unit\Sales;

use App\Models\User;
use App\Modules\Sales\Data\SaleData;
use App\Modules\Sales\Services\SalePreviewToken;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Facade;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/** Pure token/payload fixtures bypass SaleData::from and its DB validation. */
class SalePaymentTokenTest extends TestCase
{
    private const ACTOR = '33333333-3333-4333-8333-333333333333';

    private const SITE = '11111111-1111-4111-8111-111111111111';

    private const SHIFT = '22222222-2222-4222-8222-222222222222';

    private const CUSTOMER = '44444444-4444-4444-8444-444444444444';

    // Independent Python hashlib/json oracle; no production hash builds expectations.
    private const LEGACY_CART = 'f2c662ea94397ae444a19fd0c7dd02eddd527069044f9620f79242ac32a7ddb5';

    private const MONEY_CART = 'cd471722e6e8a87962d275f6fd4042173e6c753d022121af4428699387ac9463';

    private const STOCK_HASH = '141f4f71d8938d3d0b34cff15dfda388c92ab965fb680b6e2bfe7809d4eb0404';

    private const CONTEXT_HASH = '46aa02d771aac09d7de52225d3e7e15ef0ab3719f132b8cb9b19bfefc4e8ef86';

    private const SETTLEMENT_HASH = '9556637efbfaf2c41efa601fa3a3f56def5f250a00600e62aa169055273ac15e';

    private SalePaymentTokenClock $clock;

    private SalePreviewToken $tokens;

    protected function setUp(): void
    {
        parent::setUp();
        $container = new Container;
        // Deterministic test-only key, never an application/environment key.
        $container->instance('encrypter', new Encrypter(str_repeat('T', 32), 'AES-256-CBC'));
        Container::setInstance($container);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($container);
        Model::unsetConnectionResolver();
        $this->clock = new SalePaymentTokenClock(new DateTimeImmutable('2026-12-03T02:03:04.123456Z'));
        $this->tokens = new SalePreviewToken($this->clock, new CanonicalPayload);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);
        parent::tearDown();
    }

    public function test_legacy_payload_keeps_exactly_the_original_seven_keys_and_hash(): void
    {
        $data = $this->data();
        $this->assertSame([
            'site_id' => self::SITE, 'expected_shift_id' => self::SHIFT, 'sale_kind' => 'WHOLESALE',
            'customer_id' => self::CUSTOMER, 'code' => 'SALE-UNIT', 'notes' => 'Khách sỉ',
            'groups' => [['product_id' => '55555555-5555-4555-8555-555555555555', 'total_qty' => '12.500', 'unit_price' => '32000.0000']],
        ], $data->payload());
        $this->assertCount(7, $data->payload());
        $this->assertArrayNotHasKey('amount_tendered', $data->payload());
        $this->assertArrayNotHasKey('preview_token', $data->payload());
        $this->assertSame(self::LEGACY_CART, (new CanonicalPayload)->hash($data->payload()));
    }

    public function test_schema_one_keeps_exactly_eight_claims_and_original_fingerprint(): void
    {
        $issued = $this->issue();
        $claims = $this->claims($issued['preview_token']);
        $this->assertSame($this->expectedClaims(false), $claims);
        $this->assertCount(8, $claims);
        $this->assertSame('2026-12-03T02:08:04.123456Z', $issued['expires_at']);
        $this->assertSame('d6a031498999b5e860b2dd6ee00b2ef015571151cebeaeb9a7f7a21322ae3142',
            $this->confirm($issued['preview_token'], false));
    }

    public function test_schema_two_binds_separate_context_and_settlement_with_exactly_ten_claims(): void
    {
        $issued = $this->issue(true);
        $claims = $this->claims($issued['preview_token']);
        $this->assertSame($this->expectedClaims(true), $claims);
        $this->assertCount(10, $claims);
        $this->assertSame(self::MONEY_CART, (new CanonicalPayload)->hash($this->data(amount: '250000')->payload()));
        $this->tokens->confirmContext($this->actor(), $this->data($issued['preview_token'], '250000'), $this->context());
        $this->assertSame('e9327b2432c495de52f1d4cd5d1cf0946ec3f16f4e237bfb477f26f37442a92e',
            $this->confirm($issued['preview_token'], true));
        $this->assertArrayNotHasKey('debt_before', $claims);
        $this->assertArrayNotHasKey('posted_balance', $claims);
    }

    public function test_explicit_zero_tendered_is_part_of_the_cart_and_differs_from_absent_amount(): void
    {
        $zero = $this->data(amount: '0')->payload();
        $this->assertCount(8, $zero);
        $this->assertSame('0', $zero['amount_tendered']);
        $this->assertNotSame(self::LEGACY_CART, (new CanonicalPayload)->hash($zero));
        $this->assertNotSame(self::MONEY_CART, (new CanonicalPayload)->hash($zero));
    }

    #[DataProvider('cartChanges')]
    public function test_changing_the_cart_requires_a_new_token(string $field, mixed $value): void
    {
        $token = $this->issue(true)['preview_token'];
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->tokens->confirm(
            $this->actor(), $this->data($token, '250000', [$field => $value]), $this->stock(), $this->settlement(), $this->context()));
    }

    /** @return array<string, array{string, mixed}> */
    public static function cartChanges(): array
    {
        return [
            'amount' => ['amountTendered', '250001'],
            'customer' => ['customerId', null],
            'kind' => ['saleKind', 'RETAIL'],
            'code' => ['code', 'OTHER-CODE'],
            'notes' => ['notes', 'Nội dung đã đổi'],
            'quantity' => ['groups', [['product_id' => '55555555-5555-4555-8555-555555555555', 'total_qty' => '12.501', 'unit_price' => '32000.0000']]],
        ];
    }

    #[DataProvider('identityChanges')]
    public function test_both_schemas_bind_actor_site_and_shift(bool $money, string $field): void
    {
        $token = $this->issue($money)['preview_token'];
        $actor = $this->actor($field === 'actor' ? 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb' : self::ACTOR);
        $changes = $field === 'actor' ? [] : [$field => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'];
        $data = $this->data($token, $money ? '250000' : null, $changes);
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->tokens->confirm(
            $actor, $data, $this->stock(), $money ? $this->settlement() : null, $money ? $this->context() : null));
    }

    /** @return array<string, array{bool, string}> */
    public static function identityChanges(): array
    {
        $cases = [];
        foreach ([false, true] as $money) {
            foreach (['actor', 'siteId', 'shiftId'] as $field) {
                $cases[($money ? 'money ' : 'legacy ').$field] = [$money, $field];
            }
        }

        return $cases;
    }

    #[DataProvider('contextChanges')]
    public function test_context_changes_are_stale_before_calculation_and_full_confirmation(string $field, mixed $value): void
    {
        $token = $this->issue(true)['preview_token'];
        $data = $this->data($token, '250000');
        $current = array_replace($this->context(), [$field => $value]);
        $calculated = false;
        $this->expectDomain('SETTLEMENT_PREVIEW_STALE', function () use ($data, $current, &$calculated): void {
            $this->tokens->confirmContext($this->actor(), $data, $current);
            $calculated = true;
        });
        $this->assertFalse($calculated, 'The context gate must run before deriving amounts from changed debt.');
        $this->expectDomain('SETTLEMENT_PREVIEW_STALE', fn () => $this->tokens->confirm(
            $this->actor(), $data, $this->stock(), $this->settlement(), $current));
    }

    /** @return array<string, array{string, mixed}> */
    public static function contextChanges(): array
    {
        return [
            'debt now at limit' => ['debt_before', '99999999999999999999'],
            'account version' => ['account_version', 8],
            'account identity' => ['account_id', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'],
            'session version' => ['cash_session_version', 5],
            'session identity' => ['cash_session_id', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'],
            'session state' => ['cash_session_state', 'CLOSED'],
            'activation epoch' => ['activation_epoch_id', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'],
            'period' => ['business_period_id', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'],
            'mode' => ['operating_mode', 'STOCK_ONLY'],
        ];
    }

    #[DataProvider('changedFinalFacts')]
    public function test_final_stock_and_settlement_hashes_require_reconfirmation(bool $money, string $field, string $error): void
    {
        $token = $this->issue($money)['preview_token'];
        $stock = $field === 'stock' ? array_replace($this->stock(), ['version' => 2]) : $this->stock();
        $settlement = $field === 'settlement' ? array_replace($this->settlement(), ['paid_at_checkout' => '249999']) : $this->settlement();
        $this->expectDomain($error, fn () => $this->tokens->confirm($this->actor(), $this->data($token, $money ? '250000' : null),
            $stock, $money ? $settlement : null, $money ? $this->context() : null));
    }

    /** @return array<string, array{bool, string, string}> */
    public static function changedFinalFacts(): array
    {
        return [
            'legacy FIFO changed' => [false, 'stock', 'STOCK_CHANGED'],
            'money FIFO changed' => [true, 'stock', 'SETTLEMENT_PREVIEW_STALE'],
            'money split changed' => [true, 'settlement', 'SETTLEMENT_PREVIEW_STALE'],
        ];
    }

    #[DataProvider('expiryBoundaries')]
    public function test_expiry_is_enforced_at_the_exact_second_for_both_schemas(bool $money, int $seconds, bool $valid): void
    {
        $token = $this->issue($money)['preview_token'];
        $this->clock->instant = $this->clock->instant->modify('+'.$seconds.' seconds');
        if ($valid) {
            $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/D', $this->confirm($token, $money));
        } else {
            $this->expectDomain('SALE_PREVIEW_EXPIRED', fn () => $this->confirm($token, $money));
            if ($money) {
                $this->expectDomain('SALE_PREVIEW_EXPIRED', fn () => $this->tokens->confirmContext(
                    $this->actor(), $this->data($token, '250000'), $this->context()));
            }
        }
    }

    /** @return array<string, array{bool, int, bool}> */
    public static function expiryBoundaries(): array
    {
        return ['legacy 299' => [false, 299, true], 'legacy 300' => [false, 300, false],
            'money 299' => [true, 299, true], 'money 300' => [true, 300, false], 'money 301' => [true, 301, false]];
    }

    #[DataProvider('invalidClaims')]
    public function test_authenticated_but_invalid_claim_types_shape_and_lifetime_are_rejected(bool $money, string $field, mixed $value): void
    {
        $claims = $this->expectedClaims($money);
        if ($field === 'remove') {
            unset($claims[$value]);
        } else {
            $claims[$field] = $value;
        }
        $token = Crypt::encryptString(json_encode($claims, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->confirm($token, $money));
        if ($money) {
            $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->tokens->confirmContext(
                $this->actor(), $this->data($token, '250000'), $this->context()));
        }
    }

    /** @return array<string, array{bool, string, mixed}> */
    public static function invalidClaims(): array
    {
        $cases = [];
        foreach ([false, true] as $money) {
            $prefix = $money ? 'money ' : 'legacy ';
            foreach (['schema' => '1', 'actor' => 3, 'site' => [], 'shift' => null, 'cart' => [], 'stock' => false,
                'issued' => '1796263384', 'expires' => 1796263684.0, 'extra' => true] as $field => $value) {
                $cases[$prefix.$field] = [$money, $field, $value];
            }
            $cases[$prefix.'short TTL'] = [$money, 'expires', 1796263683];
            $cases[$prefix.'long TTL'] = [$money, 'expires', 1796263685];
            $cases[$prefix.'missing stock'] = [$money, 'remove', 'stock'];
        }
        $cases['money context type'] = [true, 'context', 2];
        $cases['money settlement type'] = [true, 'settlement', []];
        $cases['money missing context'] = [true, 'remove', 'context'];

        return $cases;
    }

    public function test_future_issued_timestamp_is_rejected_even_with_valid_300_second_lifetime(): void
    {
        $claims = $this->expectedClaims(true);
        $claims['issued']++;
        $claims['expires']++;
        $token = Crypt::encryptString(json_encode($claims, JSON_THROW_ON_ERROR));
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->confirm($token, true));
    }

    #[DataProvider('malformedTokens')]
    public function test_bad_ciphertext_and_authenticated_non_object_json_are_invalid(string $raw, bool $encrypt): void
    {
        $token = $encrypt ? Crypt::encryptString($raw) : $raw;
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->confirm($token, true));
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->tokens->confirmContext(
            $this->actor(), $this->data($token, '250000'), $this->context()));
    }

    /** @return array<string, array{string, bool}> */
    public static function malformedTokens(): array
    {
        return ['plaintext' => ['not-an-encrypted-token', false], 'empty' => ['', false],
            'bad JSON' => ['{', true], 'null' => ['null', true], 'string' => ['"text"', true], 'list' => ['[]', true]];
    }

    public function test_modifying_the_ciphertext_cannot_change_authenticated_claims(): void
    {
        $token = $this->issue(true)['preview_token'];
        $payload = json_decode(base64_decode($token, true), true, 32, JSON_THROW_ON_ERROR);
        $payload['mac'] = str_repeat('0', 64);
        $forged = base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->confirm($forged, true));
    }

    public function test_schema_one_and_two_cannot_be_used_interchangeably(): void
    {
        $legacy = $this->issue()['preview_token'];
        $money = $this->issue(true)['preview_token'];
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->confirm($legacy, true));
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->confirm($money, false));
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->tokens->confirmContext(
            $this->actor(), $this->data($legacy, '250000'), $this->context()));
    }

    public function test_money_issue_requires_explicit_separate_context_facts(): void
    {
        $this->expectException(LogicException::class);
        $this->tokens->issue($this->actor(), $this->data(amount: '250000'), $this->stock(), $this->settlement());
    }

    public function test_money_confirmation_requires_explicit_separate_context_facts(): void
    {
        $token = $this->issue(true)['preview_token'];
        $this->expectException(LogicException::class);
        $this->tokens->confirm($this->actor(), $this->data($token, '250000'), $this->stock(), $this->settlement());
    }

    private function actor(string $id = self::ACTOR): User
    {
        return (new User)->setRawAttributes(['id' => $id]);
    }

    /** @param array<string, mixed> $replace */
    private function data(?string $token = null, ?string $amount = null, array $replace = []): SaleData
    {
        $values = array_replace(['siteId' => self::SITE, 'shiftId' => self::SHIFT, 'saleKind' => 'WHOLESALE',
            'customerId' => self::CUSTOMER, 'code' => 'SALE-UNIT', 'notes' => 'Khách sỉ',
            'groups' => [['product_id' => '55555555-5555-4555-8555-555555555555', 'total_qty' => '12.500', 'unit_price' => '32000.0000']],
            'totalQty' => '12.500', 'previewToken' => $token, 'amountTendered' => $amount], $replace);
        $reflection = new ReflectionClass(SaleData::class);
        $data = $reflection->newInstanceWithoutConstructor();
        $reflection->getConstructor()->invokeArgs($data, array_values($values));

        return $data;
    }

    /** @return array<string, mixed> */
    private function stock(): array
    {
        return ['version' => 1, 'allocations' => [['lot_id' => '66666666-6666-4666-8666-666666666666', 'qty' => '12.500', 'condition' => 'SELLABLE']]];
    }

    /** @return array<string, mixed> */
    private function context(): array
    {
        return ['site_id' => self::SITE, 'shift_id' => self::SHIFT, 'business_period_id' => '77777777-7777-4777-8777-777777777777',
            'operating_mode' => 'STOCK_AND_CASH', 'activation_epoch_id' => '88888888-8888-4888-8888-888888888888',
            'cash_session_state' => 'OPEN', 'cash_session_id' => '99999999-9999-4999-8999-999999999999', 'cash_session_version' => 4,
            'account_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'account_version' => 7, 'debt_before' => '1000000'];
    }

    /** @return array<string, mixed> */
    private function settlement(): array
    {
        return ['sale_kind' => 'WHOLESALE', 'total_at_checkout' => '400000', 'amount_tendered' => '250000',
            'change_amount' => '0', 'retained_amount' => '250000', 'paid_at_checkout' => '250000',
            'debt_added_at_checkout' => '150000', 'debt_collection_amount' => '0', 'debt_before' => '1000000', 'debt_after' => '1150000'];
    }

    /** @return array{preview_token: string, expires_at: string} */
    private function issue(bool $money = false): array
    {
        return $this->tokens->issue($this->actor(), $this->data(amount: $money ? '250000' : null), $this->stock(),
            $money ? $this->settlement() : null, $money ? $this->context() : null);
    }

    private function confirm(string $token, bool $money): string
    {
        return $this->tokens->confirm($this->actor(), $this->data($token, $money ? '250000' : null), $this->stock(),
            $money ? $this->settlement() : null, $money ? $this->context() : null);
    }

    /** @return array<string, mixed> */
    private function claims(string $token): array
    {
        return json_decode(Crypt::decryptString($token), true, 32, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function expectedClaims(bool $money): array
    {
        return ['schema' => $money ? 2 : 1, 'actor' => self::ACTOR, 'site' => self::SITE, 'shift' => self::SHIFT,
            'cart' => $money ? self::MONEY_CART : self::LEGACY_CART, 'stock' => self::STOCK_HASH, 'issued' => 1796263384, 'expires' => 1796263684,
            ...($money ? ['settlement' => self::SETTLEMENT_HASH, 'context' => self::CONTEXT_HASH] : [])];
    }

    private function expectDomain(string $code, callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected '.$code.'.');
        } catch (DomainError $error) {
            $this->assertSame($code, $error->errorCode);
            $this->assertSame(409, $error->httpStatus);
        }
    }
}

final class SalePaymentTokenClock implements Clock
{
    public function __construct(public DateTimeImmutable $instant) {}

    public function now(): DateTimeImmutable
    {
        return $this->instant;
    }
}
