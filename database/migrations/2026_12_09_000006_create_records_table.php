<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per achievement (one course taught, one paper, one grant, one activity).
     * Fields that differ per component (hours, index, role, level...) go in `data`.
     * `source` says where it came from, so integrations can replace manual entry later
     * without touching the rest of the system.
     */
    public function up(): void
    {
        Schema::create('records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('component_id')->constrained()->restrictOnDelete();
            $table->string('criterion_key', 20)->nullable(); // for fixed-criteria components (I-C, V-A)
            $table->string('session', 20)->nullable();       // academic session / semester, e.g. "1", "2", "262"
            $table->string('title')->nullable();
            $table->json('data')->nullable();
            $table->text('evidence')->nullable();            // description or link to evidence

            $table->string('source', 20)->default('manual'); // manual, hr, sp3, rms, import_2019
            $table->string('source_ref')->nullable();        // id in the source system, makes re-imports idempotent
            $table->timestamps();

            $table->index(['evaluation_id', 'component_id']);
            $table->unique(['evaluation_id', 'source', 'source_ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('records');
    }
};
