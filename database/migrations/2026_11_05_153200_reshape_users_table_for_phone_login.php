<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->dropColumn(['name', 'email', 'email_verified_at', 'password', 'remember_token']);

            $table->string('phone', 13)->unique()->after('id');
            $table->string('username', 20)->nullable()->unique()->after('phone');
            $table->string('avatar_path')->nullable()->after('username');
            $table->json('settings')->after('avatar_path');
            $table->timestamp('phone_verified_at')->nullable()->after('settings');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropUnique(['username']);
            $table->dropColumn(['phone', 'username', 'avatar_path', 'settings', 'phone_verified_at']);

            $table->string('name')->after('id');
            $table->string('email')->unique()->after('name');
            $table->timestamp('email_verified_at')->nullable()->after('email');
            $table->string('password')->after('email_verified_at');
            $table->rememberToken()->after('password');
        });
    }
};
