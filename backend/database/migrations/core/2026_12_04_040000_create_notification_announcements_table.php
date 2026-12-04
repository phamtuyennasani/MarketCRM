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
        Schema::create('notification_announcements', function (Blueprint $table): void {
            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('code', 60)->unique();
            $table->string('scope_type', 24);
            $table->json('site_ids');
            $table->json('target_user_ids')->nullable();
            $table->string('title', 160);
            $table->text('body');
            $table->unsignedInteger('version')->default(1);
            $table->foreignUuid('created_by')->charset('ascii')->collation('ascii_bin')->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['scope_type', 'created_at']);
            $table->index(['created_by', 'created_at']);
        });

        DB::statement("ALTER TABLE notification_announcements ADD CONSTRAINT notification_announcements_scope_check CHECK (scope_type IN ('ALL_SITES', 'SELECTED_SITES', 'SELECTED_USERS'))");
        DB::statement('ALTER TABLE notification_announcements ADD CONSTRAINT notification_announcements_version_check CHECK (version >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_announcements');
    }
};
