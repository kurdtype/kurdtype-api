<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The binary collation compares letters exactly. The default one treats
     * some different Arabic-script letters as equal, which would make two
     * different Kurdish words collide on the unique index.
     */
    public function up(): void
    {
        Schema::create('words', function (Blueprint $table) {
            $table->id();
            $table->string('word', 64)->collation('utf8mb4_bin')->unique();
            $table->unsignedTinyInteger('length');
            $table->unsignedInteger('frequency_rank');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('words');
    }
};
