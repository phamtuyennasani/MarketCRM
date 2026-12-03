<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Corrections;

use App\Modules\Payments\Corrections\Data\CurrentCorrectionClaim;
use App\Modules\Payments\Corrections\Queries\NullReceiptGraphReader;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/GraphFixture.php';

final class StagedCorrectionProofTest extends TestCase
{
    public function test_staged_effect_is_derived_from_verified_prior_graph_and_pending_approval(): void
    {
        [$f, $claim, $id] = $this->staged();
        $before = $f->proof->beforePosting($f->graph(), $claim, $id);
        $leg = (new CorrectionSourceProof($f->plans))->postingEffect($f->rows['corrections'][0], $before, $f->graph(), $claim, $f->rows['effects'][0]['id']);
        self::assertSame(1, $before->body['source_version']);
        self::assertSame('100', $before->body['money']['retained']);
        self::assertSame('20', $leg['signed_amount']);
        self::assertSame('900', $leg['balance_before']);
        self::assertSame('920', $leg['balance_after']);
        self::assertSame('2', $leg['sequence_after']);
        self::assertSame([], $f->rows['entries']);
    }

    public function test_second_customer_leg_can_follow_first_entry_without_accepting_arbitrary_delta(): void
    {
        [$f, $claim, $id, $originalEntries] = $this->staged(true);
        $first = $f->rows['effects'][0];
        $f->rows['effects'][0]['entry_id'] = $originalEntries[0]['id'];
        $f->rows['entries'][] = $originalEntries[0];
        foreach ($f->rows['accounts'] as &$account) {
            if ($account['id'] === $first['account_id']) {
                $account = [...$account, 'balance' => $first['balance_after'], 'version' => $first['version_after'], 'last_sequence' => $first['sequence_after']];
            }
        }
        unset($account);
        $before = $f->proof->beforePosting($f->graph(), $claim, $id);
        $second = $f->rows['effects'][1];
        $leg = (new CorrectionSourceProof($f->plans))->postingEffect($f->rows['corrections'][0], $before, $f->graph(), $claim, $second['id']);
        self::assertSame('-40', $leg['signed_amount']);
        self::assertSame(2, $leg['line_no']);
    }

    #[DataProvider('changedFacts')]
    public function test_staged_effect_rejects_changed_leg_or_current_account(string $table, string $field, mixed $value, string $error): void
    {
        [$f, $claim, $id] = $this->staged();
        $f->rows[$table][0][$field] = $value;
        try {
            $before = $f->proof->beforePosting($f->graph(), $claim, $id);
            (new CorrectionSourceProof($f->plans))->postingEffect($f->rows['corrections'][0], $before, $f->graph(), $claim, $f->rows['effects'][0]['id']);
            self::fail('Expected '.$error);
        } catch (DomainError $e) {
            self::assertSame($error, $e->errorCode);
        }
    }

    public static function changedFacts(): iterable
    {
        yield 'delta' => ['effects', 'signed_amount', '21', 'CORRECTION_EFFECT_PLAN'];
        yield 'line' => ['effects', 'line_no', 2, 'CORRECTION_EFFECT_SCOPE'];
        yield 'scope' => ['effects', 'site_id', GraphFixture::id(99), 'CORRECTION_EFFECT_SCOPE'];
        yield 'already linked' => ['effects', 'entry_id', GraphFixture::id(99), 'CORRECTION_STAGED_EFFECT'];
        yield 'balance changed' => ['accounts', 'balance', '899', 'CORRECTION_ACCOUNT_CHANGED'];
        yield 'account version changed' => ['accounts', 'version', 3, 'CORRECTION_ACCOUNT_CHANGED'];
        yield 'account sequence changed' => ['accounts', 'last_sequence', '2', 'CORRECTION_ACCOUNT_CHANGED'];
        yield 'before mismatch' => ['corrections', 'before_fingerprint', str_repeat('b', 64), 'CORRECTION_BEFORE_MANIFEST'];
        yield 'not current posting' => ['corrections', 'status', 'PENDING_APPROVAL', 'CORRECTION_STAGED_SOURCE'];
    }

    public function test_existing_typed_entry_prevents_second_post_even_before_backlink_update(): void
    {
        [$f, $claim, $id, $entries] = $this->staged();
        $f->rows['entries'] = $entries;
        $before = $f->proof->beforePosting($f->graph(), $claim, $id);
        try {
            (new CorrectionSourceProof($f->plans))->postingEffect($f->rows['corrections'][0], $before, $f->graph(), $claim, $f->rows['effects'][0]['id']);
            self::fail('Expected duplicate typed entry rejection.');
        } catch (DomainError $e) {
            self::assertSame('CORRECTION_EFFECT_ALREADY_POSTED', $e->errorCode);
        }
    }

    public function test_core_null_reader_rejects_before_any_database_dependency(): void
    {
        try {
            (new NullReceiptGraphReader)->read(GraphFixture::id(1), 'not-a-database');
            self::fail('Core must not query money.');
        } catch (DomainError $e) {
            self::assertSame('OPERATING_MODE_UNSUPPORTED', $e->errorCode);
        }
    }

    private function staged(bool $customer = false): array
    {
        $f = new GraphFixture;
        $f->materialize();
        $root = $f->rows['root'];
        $id = $f->post($f->request($customer ? 'CUSTOMER' : 'AMOUNT'));
        $entries = $f->rows['entries'];
        $f->rows['entries'] = [];
        $f->rows['root'] = $root;
        $f->rows['postings'] = [];
        $f->rows['corrections'][0]['status'] = 'POSTING';
        $f->rows['corrections'][0]['version'] = 1;
        $f->rows['corrections'][0]['posted_at'] = null;
        foreach ($f->rows['segments'] as &$segment) {
            if ($segment['revision'] > 1) {
                $segment['status'] = 'POSTING';
            }
        }
        unset($segment);
        foreach ($f->rows['effects'] as &$effect) {
            $effect['entry_id'] = null;
            foreach ($f->rows['accounts'] as &$account) {
                if ($account['id'] === $effect['account_id']) {
                    $account = [...$account, 'balance' => $effect['balance_before'], 'version' => $effect['version_before'], 'last_sequence' => $effect['sequence_before']];
                }
            }
            unset($account);
        }
        unset($effect);
        $request = &$f->rows['requests'][1];
        $request = [...$request, 'request_key' => 'current-approval', 'posted_at' => null, 'result_reference' => null, 'result_payload' => null];
        $claim = CurrentCorrectionClaim::fromRow($request,
            new CommandContext(GraphFixture::id(20), CorrectionSourceProof::APPROVE, 'current-approval', GraphFixture::id(2)));
        unset($request);

        return [$f, $claim, $id, $entries];
    }
}
