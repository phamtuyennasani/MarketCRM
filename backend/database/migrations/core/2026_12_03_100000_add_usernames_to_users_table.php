<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('username', 64)->charset('ascii')->collation('ascii_general_ci')->nullable()->unique();
            });
        }
        if (! Schema::hasIndex('users', 'users_username_unique')) {
            Schema::table('users', fn (Blueprint $table) => $table->unique('username'));
        }

        DB::transaction(function (): void {
            $taken = array_fill_keys(DB::table('users')->whereNotNull('username')->pluck('username')->map(strtolower(...))->all(), true);
            foreach (DB::table('users')->whereNull('username')->orderBy('id')->lockForUpdate()->get(['id', 'email']) as $user) {
                $local = strtolower(explode('@', $user->email, 2)[0]);
                $base = substr(trim(preg_replace('/[^a-z0-9._-]+/', '-', $local) ?? '', '.-_'), 0, 64);
                $base = $base === '' ? 'user' : $base;
                $username = $base;
                $suffix = 2;
                while (isset($taken[$username])) {
                    $ending = '.'.$suffix++;
                    $username = substr($base, 0, 64 - strlen($ending)).$ending;
                }
                DB::table('users')->where('id', $user->id)->whereNull('username')->update(['username' => $username]);
                $taken[$username] = true;
            }
        });

        Schema::table('users', fn (Blueprint $table) => $table->string('username', 64)->charset('ascii')->collation('ascii_general_ci')->nullable(false)->change());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('username'));
    }
};
