<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->char('owner_user_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('site_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('purpose', 32)->default('PRODUCT_IMAGE');
            $table->string('disk', 40)->default('local');
            $table->string('path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->foreign('owner_user_id')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('site_id')->references('id')->on('sites')->restrictOnDelete()->restrictOnUpdate();
            $table->index(['owner_user_id', 'created_at']);
        });

        foreach (['products', 'suppliers', 'customers', 'reasons'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
                $table->string('code', 40)->charset('ascii')->collation('ascii_bin')->unique();
                $table->string('name', 200);
                if ($name === 'products') {
                    $table->string('category', 100)->nullable();
                    $table->char('image_attachment_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
                    $table->string('unit', 10)->default('kg');
                    $table->foreign('image_attachment_id')->references('id')->on('attachments')->restrictOnDelete()->restrictOnUpdate();
                }
                if (in_array($name, ['suppliers', 'customers'], true)) {
                    $table->string('phone', 32)->nullable();
                    $table->string('address', 500)->nullable();
                    $table->text('notes')->nullable();
                }
                if ($name === 'suppliers') {
                    $table->string('contact', 200)->nullable();
                }
                if ($name === 'customers') {
                    $table->string('phone_normalized', 20)->nullable()->index();
                    $table->string('type', 20)->default('WHOLESALE');
                }
                if ($name === 'reasons') {
                    $table->string('type', 20);
                }
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('version')->default(1);
                $table->dateTime('created_at', 6)->nullable();
                $table->dateTime('updated_at', 6)->nullable();
                $table->index(['is_active', 'name']);
            });
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_version_positive CHECK (version >= 1)");
        }
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_unit_kg CHECK (unit = 'kg')");
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_type_valid CHECK (type IN ('WHOLESALE', 'RETAIL'))");
        DB::statement("ALTER TABLE reasons ADD CONSTRAINT reasons_type_valid CHECK (type IN ('WASTE', 'ADJUSTMENT'))");
    }

    public function down(): void
    {
        foreach (['reasons', 'customers', 'suppliers', 'products', 'attachments'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
