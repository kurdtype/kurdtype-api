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
     * A test now exists before its clock starts, because the clock waits for
     * the first typed character.
     */
    public function up(): void
    {
        Schema::table('tests', function (Blueprint $table) {
            $table->timestamp('started_at', 3)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Tests whose clock never started get their creation time, because the old
     * column cannot be empty.
     */
    public function down(): void
    {
        DB::table('tests')->whereNull('started_at')->update([
            'status' => 'started',
            'started_at' => DB::raw('created_at'),
        ]);

        Schema::table('tests', function (Blueprint $table) {
            $table->timestamp('started_at', 3)->nullable(false)->change();
        });
    }
};
