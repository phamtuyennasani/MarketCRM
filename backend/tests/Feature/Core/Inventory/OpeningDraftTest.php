<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Validation\ValidationException;
use Tests\Support\UsesCommittedTransferDatabase;

class OpeningDraftTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private User $actor;

    private Site $site;

    private Product $product;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->actor = User::factory()->create();
        $this->site = Site::factory()->create();
        $this->product = Product::factory()->create();
        $this->actor->roles()->attach(Role::where('code', 'manager')->sole());
        $this->actor->sites()->attach($this->site);
        app()->instance(Clock::class, new class implements Clock
        {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-02T10:00:00.123456Z');
            }
        });
    }

    private function input(): array
    {
        return ['site_id' => $this->site->id, 'code' => 'OP-DRAFT-1', 'opening_at' => '2026-12-01T23:00:00+07:00',
            'count_confirmed' => false, 'counted_total_qty' => null, 'notes' => 'Kiểm tra số cân trước khi ghi sổ.',
            'lines' => [['lot_code' => 'LOT-OPEN-1', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '3.250',
                'fifo_estimation_reason' => 'Chưa có phiếu nhận cũ; dùng mốc kiểm đếm đầu.']]];
    }

    public function test_draft_persists_normalized_lines_and_progress_without_creating_lots_or_ledger(): void
    {
        $result = app(SaveOpeningBalance::class)->handle($this->actor, 'opening-draft-create', $this->input());
        $document = OpeningBalance::findOrFail($result['document_id']);
        $this->assertSame('DRAFT', $document->status);
        $this->assertSame('3.250', $document->total_qty);
        $this->assertSame('2026-12-01 16:00:00.000000', $document->opening_at->format('Y-m-d H:i:s.u'));
        $this->assertSame('2026-12-01T16:00:00.000000Z', $document->draft_lines[0]['fifo_at']);
        $this->assertTrue($document->draft_lines[0]['fifo_date_estimated']);
        $this->assertNull($document->draft_lines[0]['unit_cost']);
        $this->assertSame('OPENING_IN_PROGRESS', $this->site->fresh()->opening_status);
        $this->assertNull($this->site->fresh()->ready_at);
        foreach (['lots', 'opening_balance_lines', 'stock_events', 'stock_movements', 'stock_balances'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('request_results', 1);
    }

    public function test_zero_opening_can_be_saved_explicitly_without_zero_quantity_lines(): void
    {
        $result = app(SaveOpeningBalance::class)->handle($this->actor, 'zero-opening-draft', [...$this->input(),
            'lines' => [], 'counted_total_qty' => '0', 'count_confirmed' => true]);
        $document = OpeningBalance::findOrFail($result['document_id']);
        $this->assertSame('0.000', $document->total_qty);
        $this->assertSame('0.000', $document->counted_total_qty);
        $this->assertTrue($document->count_confirmed);
        $this->assertSame([], $document->draft_lines);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_replay_returns_original_version_before_stale_edit_checks_without_a_second_write(): void
    {
        $action = app(SaveOpeningBalance::class);
        $input = $this->input();
        $first = $action->handle($this->actor, 'draft-original', $input);
        $second = $action->handle($this->actor, 'draft-edit', [...$input, 'version' => 1, 'notes' => 'Bản sửa mới'], $first['document_id']);
        $this->assertSame(2, $second['version']);
        $replay = $action->handle($this->actor, 'draft-original', $input);
        ksort($first);
        ksort($replay);
        $this->assertSame($first, $replay);
        $this->assertDatabaseCount('opening_balances', 1);
        $this->assertDatabaseCount('request_results', 2);
        $this->assertSame('Bản sửa mới', OpeningBalance::findOrFail($first['document_id'])->notes);
    }

    public function test_stale_version_rolls_back_claim_and_keeps_saved_draft(): void
    {
        $action = app(SaveOpeningBalance::class);
        $first = $action->handle($this->actor, 'draft-before-stale', $this->input());
        try {
            $action->handle($this->actor, 'draft-stale', [...$this->input(), 'version' => 9, 'notes' => 'Không ghi'], $first['document_id']);
            $this->fail('Stale draft must fail.');
        } catch (DomainError $error) {
            $this->assertSame('OPENING_VERSION_CONFLICT', $error->errorCode);
        }
        $this->assertSame(1, OpeningBalance::findOrFail($first['document_id'])->version);
        $this->assertDatabaseMissing('request_results', ['request_key' => 'draft-stale']);
        $this->assertNotSame('Không ghi', OpeningBalance::findOrFail($first['document_id'])->notes);
        foreach ([1.0, true, '1e0', '1.0'] as $version) {
            try {
                $action->handle($this->actor, 'invalid-version', [...$this->input(), 'version' => $version], $first['document_id']);
                $this->fail('Versions must be actual integers or digit strings.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('version', $error->errors());
            }
        }
    }

    public function test_current_site_assignment_is_required_for_direct_action_and_replay(): void
    {
        $action = app(SaveOpeningBalance::class);
        $input = $this->input();
        $action->handle($this->actor, 'draft-current-acl', $input);
        $this->actor->sites()->detach();
        foreach (['draft-current-acl', 'draft-unauthorized-new'] as $key) {
            try {
                $action->handle($this->actor, $key, $input);
                $this->fail('Missing site assignment must fail.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }
        $this->assertDatabaseCount('request_results', 1);
        $this->assertDatabaseCount('opening_balances', 1);
    }

    public function test_precision_zero_negative_and_float_quantities_fail_on_the_exact_line(): void
    {
        foreach (['0', '-1', '1.0001', '1000000000000000', 1.25] as $bad) {
            $input = $this->input();
            $input['lines'][0]['qty'] = $bad;
            try {
                app(SaveOpeningBalance::class)->handle($this->actor, 'invalid-quantity', $input);
                $this->fail('Invalid quantity must fail.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('lines.0.qty', $error->errors());
            }
        }
        $this->assertDatabaseCount('opening_balances', 0);
        $this->assertDatabaseCount('request_results', 0);
        $this->assertSame('NOT_READY', $this->site->fresh()->opening_status);
    }

    public function test_one_lot_can_have_two_conditions_but_duplicate_condition_or_conflicting_metadata_is_rejected(): void
    {
        $input = $this->input();
        $input['lines'][] = [...$input['lines'][0], 'condition' => 'HOLD', 'qty' => '1'];
        $result = app(SaveOpeningBalance::class)->handle($this->actor, 'two-conditions', $input);
        $this->assertSame('4.250', $result['total_qty']);
        foreach (['condition' => 'SELLABLE', 'product_id' => Product::factory()->create()->id] as $field => $invalid) {
            $bad = $input;
            $bad['lines'][1][$field] = $invalid;
            try {
                app(SaveOpeningBalance::class)->handle($this->actor, 'bad-lot-rows-'.$field, [...$bad, 'version' => 1], $result['document_id']);
                $this->fail('Invalid lot combination must fail.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('lines.1.'.($field === 'condition' ? 'condition' : 'lot_code'), $error->errors());
            }
        }
        $this->assertDatabaseCount('request_results', 1);
    }

    public function test_unknown_origin_requires_estimation_reason_and_known_origin_pins_fifo(): void
    {
        $input = $this->input();
        $input['lines'][0]['fifo_estimation_reason'] = '';
        try {
            app(SaveOpeningBalance::class)->handle($this->actor, 'missing-estimate', $input);
            $this->fail('Unknown original date must be marked estimated.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('lines.0.fifo_estimation_reason', $error->errors());
        }
        $input['lines'][0]['origin_received_at'] = '2026-11-30T09:10:00+07:00';
        $result = app(SaveOpeningBalance::class)->handle($this->actor, 'known-origin', $input);
        $line = OpeningBalance::findOrFail($result['document_id'])->draft_lines[0];
        $this->assertFalse($line['fifo_date_estimated']);
        $this->assertSame($line['origin_received_at'], $line['fifo_at']);
        $this->assertNull($line['fifo_estimation_reason']);
    }

    public function test_invalid_calendar_future_and_out_of_database_range_instants_do_not_write(): void
    {
        foreach (['2026-02-31T00:00:00Z', '0001-01-01T00:00:00Z', '2026-12-03T00:00:00Z', '2026-12-01 17:00:00'] as $instant) {
            try {
                app(SaveOpeningBalance::class)->handle($this->actor, 'invalid-instant', [...$this->input(), 'opening_at' => $instant]);
                $this->fail('An invalid or ambiguous instant must fail.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('opening_at', $error->errors());
            }
        }
        $this->assertDatabaseCount('opening_balances', 0);
        $this->assertDatabaseCount('request_results', 0);
    }

    public function test_prices_need_separate_write_permission_and_cannot_be_silently_erased_by_a_reader_without_price_access(): void
    {
        $action = app(SaveOpeningBalance::class);
        $input = $this->input();
        $input['lines'][0]['unit_cost'] = '12500';
        $first = $action->handle($this->actor, 'priced-draft', $input);
        $role = $this->actor->roles()->sole();
        $role->permissions()->where('code', 'costs.view')->get()->each(fn ($permission) => $role->permissions()->detach($permission));
        $plain = $this->input();
        try {
            $action->handle($this->actor, 'erase-hidden-cost', [...$plain, 'version' => 1], $first['document_id']);
            $this->fail('An invisible draft price must not be erased silently.');
        } catch (AuthorizationException) {
            $this->assertSame('12500.0000', OpeningBalance::findOrFail($first['document_id'])->draft_lines[0]['unit_cost']);
        }
        $role->permissions()->where('code', 'costs.manage')->get()->each(fn ($permission) => $role->permissions()->detach($permission));
        try {
            $action->handle($this->actor, 'unpermitted-price', [...$input, 'code' => 'OP-NEW']);
            $this->fail('Writing a price needs separate permission.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('opening_balances', 1);
        }
        $this->assertSame(1, RequestResult::count());
    }

    public function test_a_price_reader_can_keep_a_price_but_cannot_clear_change_or_remove_it(): void
    {
        $action = app(SaveOpeningBalance::class);
        $input = $this->input();
        $input['lines'][0]['unit_cost'] = '12500';
        $first = $action->handle($this->actor, 'price-reader-before', $input);
        $role = $this->actor->roles()->sole();
        $role->permissions()->where('code', 'costs.manage')->get()->each(fn ($permission) => $role->permissions()->detach($permission));
        $kept = $action->handle($this->actor, 'price-reader-notes', [...$input, 'version' => 1, 'notes' => 'Đối chiếu xong'], $first['document_id']);
        $this->assertSame(2, $kept['version']);
        $this->assertSame('12500.0000', OpeningBalance::findOrFail($first['document_id'])->draft_lines[0]['unit_cost']);

        foreach (['clear' => null, 'empty' => '', 'change' => '12501', 'remove' => null] as $operation => $cost) {
            $changed = [...$input, 'version' => 2];
            $changed['lines'][0]['unit_cost'] = $cost;
            if ($operation === 'remove') {
                $changed['lines'] = [];
            }
            try {
                $action->handle($this->actor, 'price-reader-'.$operation, $changed, $first['document_id']);
                $this->fail('A price reader must not change or delete the saved price.');
            } catch (AuthorizationException) {
                $document = OpeningBalance::findOrFail($first['document_id']);
                $this->assertSame(2, $document->version);
                $this->assertSame('12500.0000', $document->draft_lines[0]['unit_cost']);
                $this->assertDatabaseMissing('request_results', ['request_key' => 'price-reader-'.$operation]);
            }
        }
        $this->assertDatabaseCount('request_results', 2);
    }

    public function test_the_cost_due_date_requires_price_write_permission_even_while_the_price_is_unknown(): void
    {
        $action = app(SaveOpeningBalance::class);
        $input = $this->input();
        $input['lines'][0]['cost_due_date'] = '2026-12-04';
        $first = $action->handle($this->actor, 'cost-due-before', $input);
        $role = $this->actor->roles()->sole();
        $role->permissions()->where('code', 'costs.manage')->get()->each(fn ($permission) => $role->permissions()->detach($permission));
        foreach (['clear' => null, 'change' => '2026-12-05'] as $operation => $due) {
            $changed = [...$input, 'version' => 1];
            $changed['lines'][0]['cost_due_date'] = $due;
            try {
                $action->handle($this->actor, 'cost-due-'.$operation, $changed, $first['document_id']);
                $this->fail('The promised date is price metadata and requires its write permission.');
            } catch (AuthorizationException) {
                $this->assertSame('2026-12-04', OpeningBalance::findOrFail($first['document_id'])->draft_lines[0]['cost_due_date']);
            }
        }
        try {
            $action->handle($this->actor, 'new-unpermitted-due', [...$input, 'code' => 'OP-DUE-NEW']);
            $this->fail('An unknown price does not permit an unauthorized due date.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('opening_balances', 1);
            $this->assertDatabaseCount('request_results', 1);
        }
    }
}
