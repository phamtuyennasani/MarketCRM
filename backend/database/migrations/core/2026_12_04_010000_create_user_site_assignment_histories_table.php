<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_site_assignment_histories', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->char('user_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('from_site_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('to_site_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->json('from_site_ids');
            $table->json('to_site_ids');
            $table->char('changed_by', 36)->charset('ascii')->collation('ascii_bin');
            $table->dateTime('changed_at', 6);
            $table->string('note', 1000)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->foreign('user_id', 'usah_user_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('from_site_id', 'usah_from_site_fk')->references('id')->on('sites')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('to_site_id', 'usah_to_site_fk')->references('id')->on('sites')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('changed_by', 'usah_changed_by_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->index(['user_id', 'changed_at', 'id'], 'usah_user_changed_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_site_assignment_histories');
    }
};
