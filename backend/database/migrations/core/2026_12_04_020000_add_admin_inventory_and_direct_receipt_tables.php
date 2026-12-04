<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->dropForeign('goods_receipts_site_shift_period_foreign');
        });
        DB::statement('ALTER TABLE goods_receipts MODIFY shift_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL, MODIFY business_period_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL');
        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->string('receipt_channel', 16)->charset('ascii')->collation('ascii_bin')->default('FIELD')->after('status');
            $table->string('delivery_ref', 120)->charset('ascii')->collation('ascii_bin')->nullable()->after('receipt_channel');
            $table->foreign(['site_id', 'shift_id', 'business_period_id'], 'goods_receipts_site_shift_period_foreign')
                ->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['site_id', 'delivery_ref'], 'goods_receipts_site_delivery_ref_unique');
        });
        DB::statement("ALTER TABLE goods_receipts ADD CONSTRAINT goods_receipts_channel_shift_check CHECK ((receipt_channel = 'FIELD' AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (receipt_channel = 'OFFICE' AND ((shift_id IS NULL AND business_period_id IS NULL) OR (shift_id IS NOT NULL AND business_period_id IS NOT NULL))))");

        Schema::table('lot_sale_price_suggestions', function (Blueprint $table): void {
            $table->string('reason', 500)->nullable()->after('changed_by');
        });

        DB::statement('ALTER TABLE stock_movements DROP CHECK stock_movements_shift_check');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_shift_check CHECK ((event_type = 'OPENING' AND shift_id IS NULL AND business_period_id IS NULL) OR (event_type IN ('SUPPLIER_RECEIPT', 'ADMIN_STOCK_ADJUSTMENT') AND ((shift_id IS NULL AND business_period_id IS NULL) OR (shift_id IS NOT NULL AND business_period_id IS NOT NULL))) OR (event_type NOT IN ('OPENING', 'SUPPLIER_RECEIPT', 'ADMIN_STOCK_ADJUSTMENT') AND shift_id IS NOT NULL AND business_period_id IS NOT NULL))");

        Schema::create('admin_stock_adjustments', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('code', 60)->charset('ascii')->collation('ascii_bin')->unique();
            $table->char('site_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('reason_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('reason_text', 500);
            $table->text('notes');
            $table->char('reference_adjustment_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('status', 20)->charset('ascii')->collation('ascii_bin')->default('POSTED');
            $table->unsignedInteger('version')->default(1);
            $table->char('posted_by', 36)->charset('ascii')->collation('ascii_bin');
            $table->dateTime('posted_at', 6);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->foreign('site_id', 'asa_site_fk')->references('id')->on('sites')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('reason_id', 'asa_reason_fk')->references('id')->on('reasons')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('posted_by', 'asa_posted_by_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['id', 'site_id'], 'asa_id_site_unique');
            $table->index(['site_id', 'posted_at', 'id'], 'asa_site_posted_idx');
        });
        Schema::table('admin_stock_adjustments', function (Blueprint $table): void {
            $table->foreign(['reference_adjustment_id', 'site_id'], 'asa_reference_site_fk')
                ->references(['id', 'site_id'])->on('admin_stock_adjustments')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE admin_stock_adjustments ADD CONSTRAINT asa_values_check CHECK (status = 'POSTED' AND version >= 1 AND CHAR_LENGTH(TRIM(reason_text)) > 0 AND CHAR_LENGTH(TRIM(notes)) > 0)");

        Schema::create('admin_stock_adjustment_lines', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->char('admin_stock_adjustment_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('site_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->unsignedInteger('line_no');
            $table->char('lot_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('product_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->string('condition', 20)->charset('ascii')->collation('ascii_bin');
            $table->decimal('qty_before', 18, 3);
            $table->decimal('qty_delta', 18, 3);
            $table->decimal('qty_after', 18, 3);
            $table->unsignedInteger('lot_balance_version_before')->default(0);
            $table->string('source_basis', 500)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->foreign(['admin_stock_adjustment_id', 'site_id'], 'asal_parent_site_fk')
                ->references(['id', 'site_id'])->on('admin_stock_adjustments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('lot_id', 'asal_lot_fk')->references('id')->on('lots')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('product_id', 'asal_product_fk')->references('id')->on('products')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['admin_stock_adjustment_id', 'line_no'], 'asal_line_no_unique');
            $table->unique(['admin_stock_adjustment_id', 'lot_id', 'condition'], 'asal_lot_condition_unique');
            $table->index(['site_id', 'lot_id', 'created_at'], 'asal_site_lot_idx');
        });
        DB::statement("ALTER TABLE admin_stock_adjustment_lines ADD CONSTRAINT asal_values_check CHECK (`condition` IN ('SELLABLE', 'HOLD') AND line_no >= 1 AND qty_before >= 0 AND qty_delta <> 0 AND qty_after >= 0 AND qty_after = qty_before + qty_delta AND (qty_delta < 0 OR (source_basis IS NOT NULL AND CHAR_LENGTH(TRIM(source_basis)) > 0)))");
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_stock_adjustment_lines');
        Schema::table('admin_stock_adjustments', fn (Blueprint $table) => $table->dropForeign('asa_reference_site_fk'));
        Schema::dropIfExists('admin_stock_adjustments');

        DB::statement('ALTER TABLE stock_movements DROP CHECK stock_movements_shift_check');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_shift_check CHECK ((event_type = 'OPENING' AND shift_id IS NULL AND business_period_id IS NULL) OR (event_type <> 'OPENING' AND shift_id IS NOT NULL AND business_period_id IS NOT NULL))");

        Schema::table('lot_sale_price_suggestions', fn (Blueprint $table) => $table->dropColumn('reason'));

        DB::statement('ALTER TABLE goods_receipts DROP CHECK goods_receipts_channel_shift_check');
        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->dropUnique('goods_receipts_site_delivery_ref_unique');
            $table->dropForeign('goods_receipts_site_shift_period_foreign');
            $table->dropColumn(['receipt_channel', 'delivery_ref']);
        });
        DB::statement('ALTER TABLE goods_receipts MODIFY shift_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, MODIFY business_period_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->foreign(['site_id', 'shift_id', 'business_period_id'], 'goods_receipts_site_shift_period_foreign')
                ->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
        });
    }
};
