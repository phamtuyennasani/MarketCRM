<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->unsignedInteger('version')->default(1));
        Schema::create('sites', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('code', 40)->unique();
            $table->string('name', 160);
            $table->string('location_note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->enum('opening_status', ['NOT_READY', 'OPENING_IN_PROGRESS', 'READY_TO_OPERATE'])->default('NOT_READY');
            $table->dateTime('ready_at', 6)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
        });
        foreach (['roles', 'permissions'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
                $table->string('code', 100)->charset('ascii')->collation('ascii_bin')->unique();
                $table->string('name', 160);
                if ($name === 'permissions') {
                    $table->boolean('is_site_scoped')->default(true);
                } else {
                    $table->unsignedInteger('version')->default(1);
                }
                $table->dateTime('created_at', 6)->nullable();
                $table->dateTime('updated_at', 6)->nullable();
            });
        }
        foreach (['role_permission' => ['role' => 'roles', 'permission' => 'permissions'], 'role_user' => ['role' => 'roles', 'user' => 'users'], 'user_sites' => ['user' => 'users', 'site' => 'sites']] as $name => $relations) {
            Schema::create($name, function (Blueprint $table) use ($relations): void {
                foreach ($relations as $column => $parent) {
                    $table->char($column.'_id', 36)->charset('ascii')->collation('ascii_bin');
                    $table->foreign($column.'_id')->references('id')->on($parent)->restrictOnDelete()->restrictOnUpdate();
                }
                $table->primary(array_map(fn (string $column) => $column.'_id', array_keys($relations)));
            });
        }
        Schema::create('auth_devices', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->char('user_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->unsignedBigInteger('token_id')->nullable()->unique();
            $table->foreign('token_id')->references('id')->on('personal_access_tokens')->restrictOnDelete()->restrictOnUpdate();
            $table->string('name', 120);
            $table->string('platform', 20);
            $table->dateTime('last_seen_at', 6)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('expires_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->index(['user_id', 'revoked_at']);
        });
        foreach (['request_results', 'audit_logs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreign('site_id')->references('id')->on('sites')->restrictOnDelete()->restrictOnUpdate());
        }
    }

    public function down(): void
    {
        foreach (['request_results', 'audit_logs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropForeign(['site_id']));
        }
        foreach (['auth_devices', 'user_sites', 'role_user', 'role_permission', 'permissions', 'roles', 'sites'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('version'));
    }
};
