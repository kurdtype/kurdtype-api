<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Accounts gain an email, a password and an admin flag, and a phone number
     * becomes optional. Login codes become verification codes that can go to an
     * email or a phone, for confirming an address or resetting a password.
     * Existing codes were all WhatsApp login codes, so they take the defaults.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 13)->nullable()->change();
            $table->string('email')->nullable()->unique()->after('phone');
            $table->timestamp('email_verified_at')->nullable()->after('email');
            $table->string('password')->nullable()->after('email_verified_at');
            $table->timestamp('username_changed_at')->nullable()->after('username');
            $table->boolean('is_admin')->default(false)->after('settings');
        });

        Schema::rename('otp_codes', 'verification_codes');

        Schema::table('verification_codes', function (Blueprint $table) {
            $table->dropIndex('otp_codes_phone_index');
            $table->renameColumn('phone', 'destination');
        });

        Schema::table('verification_codes', function (Blueprint $table) {
            $table->string('destination')->change();
            $table->string('channel', 10)->default('whatsapp')->after('destination');
            $table->string('purpose', 10)->default('verify')->after('channel');
            $table->index(['destination', 'purpose']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * Email accounts have no phone, so they cannot survive going back.
     */
    public function down(): void
    {
        Schema::table('verification_codes', function (Blueprint $table) {
            $table->dropIndex(['destination', 'purpose']);
            $table->dropColumn(['channel', 'purpose']);
        });

        DB::table('verification_codes')->whereRaw('CHAR_LENGTH(destination) > 13')->delete();

        Schema::table('verification_codes', function (Blueprint $table) {
            $table->string('destination', 13)->change();
            $table->renameColumn('destination', 'phone');
        });

        Schema::table('verification_codes', function (Blueprint $table) {
            $table->index('phone', 'otp_codes_phone_index');
        });

        Schema::rename('verification_codes', 'otp_codes');

        DB::table('users')->whereNull('phone')->delete();

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->dropColumn(['email', 'email_verified_at', 'password', 'username_changed_at', 'is_admin']);
            $table->string('phone', 13)->nullable(false)->change();
        });
    }
};
