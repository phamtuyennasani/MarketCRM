<?php

namespace Tests\Feature\Core\SaleReturns;

use App\Models\Attachment;
use App\Models\Reason;
use App\Models\SaleGroup;
use App\Models\SaleItem;
use App\Models\SaleReturnLine;
use App\Models\StockCount;
use App\Models\WasteDocument;
use App\Models\WasteDocumentLine;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InvalidatesTestSchema;
use Tests\Support\UsesGuardedDatabaseMigrations;

class DownMigrationTest extends TestCase
{
    use DatabaseMigrations, UsesGuardedDatabaseMigrations {
        UsesGuardedDatabaseMigrations::runDatabaseMigrations insteadof DatabaseMigrations;
    }
    use InvalidatesTestSchema;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    public function test_downgrade_removes_only_b08_waste_and_unbinds_images_without_deleting_earlier_waste_or_files(): void
    {
        $this->assertSame(0, DB::transactionLevel());
        Storage::fake('local');
        $first = SaleReturnLine::factory()->create(['disposition' => 'DESTROY', 'condition' => 'HOLD', 'waste_reason_id' => Reason::factory()->create(['type' => 'WASTE'])->id]);
        $group = SaleGroup::factory()->create(['sale_id' => $first->sale_id, 'group_no' => 2, 'product_id' => $first->product_id]);
        $item = SaleItem::factory()->create(['sale_group_id' => $group->id, 'lot_id' => $first->lot_id, 'line_no' => 2]);
        $second = SaleReturnLine::factory()->create(['sale_item_id' => $item->id, 'sale_return_id' => $first->sale_return_id,
            'line_no' => 2, 'disposition' => 'DESTROY', 'condition' => 'HOLD', 'waste_reason_id' => Reason::factory()->create(['type' => 'WASTE'])->id]);
        $return = $first->document;
        $derived = WasteDocument::factory()->create(['shift_id' => $return->shift_id, 'sale_return_id' => $return->id, 'sale_return_version' => 1, 'total_qty' => '2']);
        foreach ([$first, $second] as $index => $fragment) {
            WasteDocumentLine::factory()->create(['waste_document_id' => $derived->id, 'sale_return_line_id' => $fragment->id,
                'lot_id' => $fragment->lot_id, 'product_id' => $fragment->product_id, 'line_no' => $index + 1, 'condition' => 'HOLD',
                'before_qty' => (string) (2 - $index), 'after_qty' => (string) (1 - $index), 'reason_id' => $fragment->waste_reason_id]);
        }
        $normal = WasteDocumentLine::factory()->create();
        $count = StockCount::factory()->create();
        $countWaste = WasteDocument::factory()->create(['shift_id' => $count->shift_id, 'stock_count_id' => $count->id, 'stock_count_version' => $count->version]);
        $countLine = WasteDocumentLine::factory()->create(['waste_document_id' => $countWaste->id]);
        $image = Attachment::factory()->create(['site_id' => $return->site_id, 'purpose' => 'SALE_RETURN_IMAGE', 'path' => 'sale-returns/proof.png',
            'bound_source_type' => 'SALE_RETURN', 'bound_source_id' => $return->id]);
        Storage::disk('local')->put($image->path, 'private-evidence-bytes');
        $existingImage = Attachment::factory()->create(['site_id' => $normal->site_id, 'purpose' => 'WASTE_IMAGE',
            'bound_source_type' => 'WASTE_DOCUMENT', 'bound_source_id' => $normal->waste_document_id]);
        $normalBefore = $normal->getRawOriginal();
        $countBefore = $countLine->getRawOriginal();
        $migration = require database_path('migrations/core/2026_12_02_160000_create_sale_return_tables.php');
        app(TestDatabaseGuard::class)->assertSafe();
        try {
            $migration->down();
            $this->assertFalse(Schema::hasTable('sale_returns'));
            $this->assertFalse(Schema::hasTable('sale_corrections'));
            $this->assertFalse(Schema::hasColumn('waste_documents', 'sale_return_id'));
            $this->assertFalse(Schema::hasColumn('waste_document_lines', 'sale_return_line_id'));
            $this->assertSame(0, DB::table('waste_documents')->where('id', $derived->id)->count());
            foreach ([$normalBefore, $countBefore] as $before) {
                $after = (array) DB::table('waste_document_lines')->where('id', $before['id'])->first();
                foreach (['sale_return_line_id', 'normal_lot_id'] as $b08Column) {
                    unset($before[$b08Column]);
                }
                $this->assertEquals($before, $after);
            }
            $this->assertTrue(DB::table('waste_documents')->where('id', $countWaste->id)->exists());
            $this->assertNull($image->fresh()->bound_source_type);
            $this->assertNull($image->fresh()->bound_source_id);
            $this->assertSame('sale-returns/proof.png', $image->fresh()->path);
            $this->assertSame('private-evidence-bytes', Storage::disk('local')->get($image->path));
            $this->assertSame('WASTE_DOCUMENT', $existingImage->fresh()->bound_source_type);
            $this->assertSame($normal->waste_document_id, $existingImage->fresh()->bound_source_id);
            $this->assertNotEmpty(DB::select("SHOW INDEX FROM waste_document_lines WHERE Key_name = 'waste_lines_lot_condition_unique'"));
        } finally {
            // Restore the expected migration stack for DatabaseMigrations teardown.
            if (! Schema::hasTable('sale_returns')) {
                $migration->up();
            }
        }
    }
}
