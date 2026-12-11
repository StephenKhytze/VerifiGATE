<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->unique()->after('name');
            $table->string('account_type', 20)->nullable()->after('username');
            $table->string('owner_type', 20)->nullable()->after('account_type');
            $table->unsignedBigInteger('owner_id')->nullable()->after('owner_type');
            $table->boolean('must_change_password')->default(false)->after('password');
            $table->timestamp('deactivated_at')->nullable()->after('must_change_password');

            // One account per owner (NULL owners are allowed many times).
            $table->unique(['owner_type', 'owner_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            // Admin-created accounts have no email.
            $table->string('email')->nullable()->change();
        });

        $this->backfill();

        Schema::table('users', function (Blueprint $table) {
            // No default on purpose: a forgotten type must fail, not become an admin.
            $table->string('account_type', 20)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['owner_type', 'owner_id']);
            $table->dropUnique(['username']);
            $table->dropColumn([
                'username', 'account_type', 'owner_type', 'owner_id',
                'must_change_password', 'deactivated_at',
            ]);
        });

        // email stays nullable: restoring NOT NULL would fail if any account has no email.
    }

    /** Existing users become admins, with a username taken from their email. */
    private function backfill(): void
    {
        $taken = [];

        DB::table('users')->orderBy('id')->get(['id', 'email'])->each(function ($user) use (&$taken) {
            $base = Str::of(Str::before((string) $user->email, '@'))->slug('_')->substr(0, 40)->toString();
            $base = $base !== '' ? $base : 'user';

            $username = isset($taken[$base]) ? "{$base}_{$user->id}" : $base;
            $taken[$username] = true;

            DB::table('users')->where('id', $user->id)->update([
                'username' => $username,
                'account_type' => 'admin',
            ]);
        });
    }
};
