<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_results', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('operation', 100)->charset('ascii')->collation('ascii_bin');
            $table->string('request_key', 128)->charset('ascii')->collation('ascii_bin');
            $table->char('actor_user_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('site_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('payload_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('result_reference', 191)->nullable();
            $table->json('result_payload')->nullable();
            $table->dateTime('posted_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['operation', 'request_key'], 'request_results_operation_key_unique');
            $table->index(['actor_user_id', 'created_at']);
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_results');
    }
};
