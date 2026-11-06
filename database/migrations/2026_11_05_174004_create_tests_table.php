<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The times keep milliseconds because the finish check compares them with
     * the test length, and whole seconds would let a test end up to 1s early.
     * wpm and raw_wpm fit the highest rejected value a log can produce:
     * 5000 characters in 15 seconds is 4000 WPM.
     */
    public function up(): void
    {
        Schema::create('tests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('duration_s');
            $table->json('words');
            $table->string('status', 20);
            $table->timestamp('started_at', 3);
            $table->timestamp('finished_at', 3)->nullable();
            $table->decimal('wpm', 6, 2)->nullable();
            $table->decimal('raw_wpm', 6, 2)->nullable();
            $table->decimal('accuracy', 5, 2)->nullable();
            $table->unsignedInteger('correct_chars')->nullable();
            $table->unsignedInteger('incorrect_chars')->nullable();
            $table->unsignedInteger('extra_chars')->nullable();
            $table->unsignedInteger('missed_chars')->nullable();
            $table->json('keystrokes')->nullable();
            $table->string('reject_reason', 32)->nullable();
            $table->timestamps(3);

            $table->index(['duration_s', 'wpm']);
            $table->index(['user_id', 'duration_s']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tests');
    }
};
