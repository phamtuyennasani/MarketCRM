<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Refunds;

use App\Modules\Payments\Refunds\Services\RefundPreviewToken;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class RefundPreviewTokenTest extends TestCase
{
    private const string ACTOR = '11111111-1111-4111-8111-111111111111';

    private const string SITE = '22222222-2222-4222-8222-222222222222';

    private const string DOCUMENT = '33333333-3333-4333-8333-333333333333';

    private const string SHIFT = '44444444-4444-4444-8444-444444444444';

    private const string SOURCE = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private RefundTokenClock $clock;

    private Encrypter $encrypter;

    private RefundPreviewToken $tokens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new RefundTokenClock(new DateTimeImmutable('2026-12-03T02:03:04.123456Z'));
        $this->encrypter = new Encrypter(str_repeat('R', 32), 'AES-256-CBC');
        $this->tokens = new RefundPreviewToken($this->clock, new CanonicalPayload, $this->encrypter);
    }

    public function test_confirmation_binds_private_facts_without_disclosing_them_and_preserves_microseconds(): void
    {
        $issued = $this->issue();
        $this->assertSame('2026-12-03T02:08:04.123456Z', $issued['expires_at']);
        $claims = $this->claims($issued['preview_token']);
        $this->assertSame(['schema', 'purpose', 'actor', 'site', 'document', 'shift', 'input', 'source', 'context', 'plan', 'issued', 'expires'], array_keys($claims));
        $this->assertSame(300, $claims['expires'] - $claims['issued']);
        $this->assertSame(self::SOURCE, $claims['source']);
        $this->assertStringNotContainsString('posted_balance', json_encode($claims, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('800000', json_encode($claims, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('990000', json_encode($claims, JSON_THROW_ON_ERROR));
        $first = $this->confirm($issued['preview_token']);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/D', $first);
        $this->assertSame($first, $this->confirm($this->issue()['preview_token']));
    }

    #[DataProvider('identities')]
    public function test_token_cannot_be_reused_for_another_identity_or_input(string $field): void
    {
        $args = $this->arguments();
        $args[$field] = $field === 'purpose' ? 'INTENT' : ($field === 'input' ? ['amount' => '101'] : '55555555-5555-4555-8555-555555555555');
        $this->error('REFUND_PREVIEW_INVALID', fn () => $this->tokens->confirm($this->issue()['preview_token'], ...array_values($args)));
    }

    /** @return array<string,array{string}> */
    public static function identities(): array
    {
        return array_combine(['purpose', 'actor', 'site', 'document', 'shift', 'input'], array_map(static fn (string $key): array => [$key], ['purpose', 'actor', 'site', 'document', 'shift', 'input']));
    }

    #[DataProvider('currentChanges')]
    public function test_changed_sources_accounts_or_reservations_fail_before_recalculation(string $field): void
    {
        $token = $this->issue()['preview_token'];
        $args = $this->arguments();
        $args[$field] = $field === 'source' ? str_repeat('b', 64) : ['posted_balance' => '990000', 'account_balance' => '800000', 'reservation_fingerprint' => str_repeat('c', 64)];
        unset($args['plan']);
        $calculated = false;
        $this->error('REFUND_PREVIEW_STALE', function () use ($token, $args, &$calculated): void {
            $this->tokens->confirmContext($token, ...array_values($args));
            $calculated = true;
        });
        $this->assertFalse($calculated);
    }

    /** @return array<string,array{string}> */
    public static function currentChanges(): array
    {
        return ['source' => ['source'], 'reservation or account' => ['context']];
    }

    public function test_changed_plan_is_stale(): void
    {
        $args = $this->arguments();
        $args['plan'] = ['refund_amount' => '101'];
        $this->error('REFUND_PREVIEW_STALE', fn () => $this->tokens->confirm($this->issue()['preview_token'], ...array_values($args)));
    }

    public function test_expiry_boundary_and_future_issue_are_rejected(): void
    {
        $token = $this->issue()['preview_token'];
        $this->clock->instant = $this->clock->instant->modify('+299 seconds');
        $this->assertNotEmpty($this->confirm($token));
        $this->clock->instant = $this->clock->instant->modify('+1 second');
        $this->error('REFUND_PREVIEW_EXPIRED', fn () => $this->confirm($token));
        $claims = $this->claims($token);
        $claims['issued'] = $this->clock->instant->getTimestamp() + 1;
        $claims['expires'] = $claims['issued'] + 300;
        $this->error('REFUND_PREVIEW_INVALID', fn () => $this->confirm($this->encrypt($claims)));
    }

    #[DataProvider('badClaims')]
    public function test_authenticated_malformed_claims_are_rejected(string $field, mixed $value): void
    {
        $claims = $this->claims($this->issue()['preview_token']);
        if ($field === 'remove') {
            unset($claims[$value]);
        } else {
            $claims[$field] = $value;
        }
        $this->error('REFUND_PREVIEW_INVALID', fn () => $this->confirm($this->encrypt($claims)));
    }

    /** @return array<string,array{string,mixed}> */
    public static function badClaims(): array
    {
        return ['schema' => ['schema', 2], 'extra' => ['private_balance', '1'], 'missing' => ['remove', 'source'],
            'hash type' => ['context', []], 'hash length' => ['plan', 'a'], 'hash uppercase' => ['source', str_repeat('A', 64)],
            'time type' => ['issued', '1796263384'], 'TTL' => ['expires', 1796263685]];
    }

    #[DataProvider('badTokens')]
    public function test_invalid_ciphertext_or_json_cannot_be_confirmed(string $raw, bool $encrypt): void
    {
        $this->error('REFUND_PREVIEW_INVALID', fn () => $this->confirm($encrypt ? $this->encrypter->encryptString($raw) : $raw));
    }

    /** @return array<string,array{string,bool}> */
    public static function badTokens(): array
    {
        return ['empty' => ['', false], 'plaintext' => ['not-token', false], 'invalid JSON' => ['{', true], 'null' => ['null', true], 'list' => ['[]', true]];
    }

    /** @return array<string,mixed> */
    private function arguments(): array
    {
        return ['purpose' => 'APPROVAL', 'actor' => self::ACTOR, 'site' => self::SITE, 'document' => self::DOCUMENT,
            'shift' => self::SHIFT, 'input' => ['amount' => '100'], 'source' => self::SOURCE,
            'context' => ['posted_balance' => '990000', 'account_balance' => '800000', 'reservation_fingerprint' => str_repeat('b', 64)],
            'plan' => ['refund_amount' => '100']];
    }

    /** @return array{preview_token:string,expires_at:string} */
    private function issue(): array
    {
        return $this->tokens->issue(...array_values($this->arguments()));
    }

    private function confirm(string $token): string
    {
        return $this->tokens->confirm($token, ...array_values($this->arguments()));
    }

    /** @return array<string,mixed> */
    private function claims(string $token): array
    {
        return json_decode($this->encrypter->decryptString($token), true, 32, JSON_THROW_ON_ERROR);
    }

    /** @param array<string,mixed> $claims */
    private function encrypt(array $claims): string
    {
        return $this->encrypter->encryptString(json_encode($claims, JSON_THROW_ON_ERROR));
    }

    private function error(string $code, callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected '.$code);
        } catch (DomainError $error) {
            $this->assertSame($code, $error->errorCode);
            $this->assertSame(409, $error->httpStatus);
        }
    }
}

final class RefundTokenClock implements Clock
{
    public function __construct(public DateTimeImmutable $instant) {}

    public function now(): DateTimeImmutable
    {
        return $this->instant;
    }
}
