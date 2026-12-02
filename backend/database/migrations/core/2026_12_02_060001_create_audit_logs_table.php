<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->char('actor_user_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('site_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('operation', 100)->charset('ascii')->collation('ascii_bin');
            $table->string('request_key', 128)->charset('ascii')->collation('ascii_bin');
            $table->string('action', 100);
            $table->string('document_id', 191)->nullable();
            $table->json('before_data');
            $table->json('after_data');
            $table->dateTime('recorded_at', 6);
            $table->index(['operation', 'request_key']);
            $table->index(['site_id', 'recorded_at']);
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
