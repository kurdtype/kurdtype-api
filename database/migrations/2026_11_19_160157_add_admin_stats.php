<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tests remember the all-time rank they reached when they finished, so
     * admins can review results that jumped into the top of a board. Daily
     * visitor counts are copied from Redis into daily_stats every night, so
     * the history survives Redis being emptied.
     */
    public function up(): void
    {
        Schema::table('tests', function (Blueprint $table) {
            $table->unsignedTinyInteger('rank_at_finish')->nullable()->after('reject_reason');
        });

        Schema::create('daily_stats', function (Blueprint $table) {
            $table->date('date')->primary();
            $table->unsignedInteger('visitors');
            $table->unsignedInteger('views');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_stats');

        Schema::table('tests', function (Blueprint $table) {
            $table->dropColumn('rank_at_finish');
        });
    }
};
