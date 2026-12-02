<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $table->string('code', 60)->charset('ascii')->collation('ascii_bin')->unique();
            $this->uuid($table, 'site_id');
            $this->uuid($table, 'shift_id');
            $this->uuid($table, 'business_period_id');
            $table->string('sale_kind', 20)->charset('ascii')->collation('ascii_bin');
            $this->reference($table, 'customer_id', 'customers', true);
            $this->reference($table, 'seller_id', 'users');
            $table->string('status', 20)->charset('ascii')->collation('ascii_bin')->default('POSTED');
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('posted_at', 6);
            $table->decimal('total_qty', 18, 3);
            $table->decimal('total_amount', 20, 0);
            $table->char('preview_fingerprint', 64)->charset('ascii')->collation('ascii_bin');
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->foreign(['site_id', 'shift_id', 'business_period_id'], 'sales_site_shift_period_foreign')->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['id', 'site_id'], 'sales_id_site_unique');
            $table->index(['site_id', 'posted_at', 'id'], 'sales_site_posted_index');
            $table->index(['business_period_id', 'site_id', 'id'], 'sales_period_site_index');
            $table->index(['customer_id', 'site_id', 'posted_at'], 'sales_customer_site_posted_index');
            $table->index(['seller_id', 'posted_at']);
        });
        DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_kind_check CHECK (sale_kind IN ('RETAIL','WHOLESALE') AND (sale_kind <> 'WHOLESALE' OR customer_id IS NOT NULL)), ADD CONSTRAINT sales_status_check CHECK (status = 'POSTED'), ADD CONSTRAINT sales_values_check CHECK (version >= 1 AND total_qty > 0 AND total_amount >= 0), ADD CONSTRAINT sales_preview_check CHECK (CHAR_LENGTH(preview_fingerprint) = 64 AND preview_fingerprint REGEXP '^[0-9a-f]{64}$')");

        Schema::create('sale_groups', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'sale_id', 'sales');
            $table->unsignedInteger('group_no');
            $this->reference($table, 'product_id', 'products');
            $table->decimal('total_qty', 18, 3);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('confirmed_amount', 20, 0);
            $table->string('rounding_rule', 40)->charset('ascii')->collation('ascii_bin')->default('LARGEST_REMAINDER_FIFO');
            $this->timestamps($table);
            // The same product may intentionally appear in different price groups.
            $table->unique(['sale_id', 'group_no'], 'sale_groups_number_unique');
            $table->unique(['sale_id', 'id', 'product_id'], 'sale_groups_sale_product_unique');
        });
        DB::statement("ALTER TABLE sale_groups ADD CONSTRAINT sale_groups_values_check CHECK (group_no >= 1 AND total_qty > 0 AND unit_price >= 0 AND confirmed_amount >= 0 AND confirmed_amount = ROUND(total_qty * unit_price, 0)), ADD CONSTRAINT sale_groups_rounding_check CHECK (rounding_rule = 'LARGEST_REMAINDER_FIFO')");

        Schema::table('lots', function (Blueprint $table): void {
            $table->unique(['id', 'product_id'], 'lots_id_product_unique');
        });
        Schema::create('sale_items', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'sale_id');
            $this->uuid($table, 'sale_group_id');
            $table->unsignedInteger('line_no');
            $this->uuid($table, 'product_id');
            $this->uuid($table, 'lot_id');
            $table->decimal('qty', 18, 3);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('exact_amount', 38, 7);
            $table->decimal('line_amount', 20, 0);
            $table->decimal('rounding_allocation', 20, 0);
            $this->timestamps($table);
            $table->foreign(['sale_id', 'sale_group_id', 'product_id'], 'sale_items_group_product_foreign')->references(['sale_id', 'id', 'product_id'])->on('sale_groups')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['lot_id', 'product_id'], 'sale_items_lot_product_foreign')->references(['id', 'product_id'])->on('lots')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['sale_id', 'line_no'], 'sale_items_number_unique');
            $table->unique(['sale_group_id', 'lot_id'], 'sale_items_group_lot_unique');
            $table->index(['lot_id', 'sale_id'], 'sale_items_lot_sale_index');
        });
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_values_check CHECK (line_no >= 1 AND qty > 0 AND unit_price >= 0 AND exact_amount >= 0 AND exact_amount = qty * unit_price AND line_amount >= 0), ADD CONSTRAINT sale_items_rounding_check CHECK (rounding_allocation IN (0,1) AND line_amount = FLOOR(exact_amount) + rounding_allocation)');
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
        Schema::table('lots', function (Blueprint $table): void {
            $table->dropUnique('lots_id_product_unique');
        });
        Schema::dropIfExists('sale_groups');
        Schema::dropIfExists('sales');
    }

    private function uuid(Blueprint $table, string $column): ColumnDefinition
    {
        return $table->char($column, 36)->charset('ascii')->collation('ascii_bin');
    }

    private function reference(Blueprint $table, string $column, string $parent, bool $nullable = false): void
    {
        $field = $this->uuid($table, $column);
        if ($nullable) {
            $field->nullable();
        }
        $table->foreign($column)->references('id')->on($parent)->restrictOnDelete()->restrictOnUpdate();
    }

    private function timestamps(Blueprint $table): void
    {
        $table->dateTime('created_at', 6)->nullable();
        $table->dateTime('updated_at', 6)->nullable();
    }
};
