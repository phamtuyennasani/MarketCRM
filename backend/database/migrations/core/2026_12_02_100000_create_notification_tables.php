<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_installations', function (Blueprint $table): void {
            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->foreignUuid('user_id')->charset('ascii')->collation('ascii_bin')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('auth_device_id')->charset('ascii')->collation('ascii_bin')->constrained('auth_devices')->restrictOnDelete();
            $table->string('platform', 20);
            $table->string('project', 100);
            $table->string('environment', 30);
            $table->text('fid');
            $table->char('fid_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('binding_version')->default(1);
            $table->char('ownership_secret_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('permission_status', 20);
            $table->dateTime('last_seen_at', 6);
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['project', 'fid_hash']);
            $table->index(['user_id', 'revoked_at']);
        });
        Schema::create('notification_events', function (Blueprint $table): void {
            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->char('event_key', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('type', 100);
            $table->string('category', 40);
            $table->json('source_ref');
            $table->json('site_ids');
            $table->json('recipient_ids');
            $table->char('content_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->dateTime('available_at', 6);
            $table->dateTime('expires_at', 6);
            $table->string('status', 30)->default('PENDING');
            $table->uuid('lease_token')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('lease_until', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->index(['status', 'available_at', 'lease_until']);
        });
        Schema::create('notification_cursors', function (Blueprint $table): void {
            $table->foreignUuid('user_id')->charset('ascii')->collation('ascii_bin')->primary()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('last_sequence')->default(0);
        });
        Schema::create('notification_inbox', function (Blueprint $table): void {
            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->foreignUuid('event_id')->charset('ascii')->collation('ascii_bin')->constrained('notification_events')->restrictOnDelete();
            $table->foreignUuid('user_id')->charset('ascii')->collation('ascii_bin')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('recipient_sequence');
            $table->string('category', 40);
            $table->json('source_ref');
            $table->dateTime('created_at', 6);
            $table->dateTime('read_at', 6)->nullable();
            $table->dateTime('resolved_at', 6)->nullable();
            $table->unique(['event_id', 'user_id']);
            $table->unique(['user_id', 'recipient_sequence']);
            $table->index(['user_id', 'read_at', 'recipient_sequence']);
        });
        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->foreignUuid('inbox_id')->charset('ascii')->collation('ascii_bin')->constrained('notification_inbox')->restrictOnDelete();
            $table->foreignUuid('installation_id')->charset('ascii')->collation('ascii_bin')->constrained('push_installations')->restrictOnDelete();
            $table->unsignedBigInteger('binding_version');
            $table->string('status', 30)->default('PENDING');
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at', 6);
            $table->uuid('lease_token')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('lease_until', 6)->nullable();
            $table->string('provider_message_id', 255)->nullable();
            $table->string('error_code', 80)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['inbox_id', 'installation_id', 'binding_version'], 'notification_deliveries_binding_unique');
            $table->index(['status', 'next_attempt_at', 'lease_until']);
        });
        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->foreignUuid('user_id')->charset('ascii')->collation('ascii_bin')->constrained('users')->restrictOnDelete();
            $table->string('category', 40);
            $table->boolean('push_enabled')->default(true);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['user_id', 'category']);
        });
    }

    public function down(): void
    {
        foreach (['notification_preferences', 'notification_deliveries', 'notification_inbox', 'notification_cursors', 'notification_events', 'push_installations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
