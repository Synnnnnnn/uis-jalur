<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crosswalk used by the import tool: which item in a source (2019 rubric, SP3, RMS, HR)
     * lands in which new component, e.g. "lnpt_2019 / A-I.1 -> V-B", "sp3 / student_score -> I-B".
     * `rule` holds any conversion detail (field renames, unit conversion, score rescaling).
     */
    public function up(): void
    {
        Schema::create('import_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 20);           // lnpt_2019, sp3, rms, hr
            $table->string('source_item', 50);
            $table->foreignId('component_id')->constrained()->cascadeOnDelete();
            $table->string('relation', 20)->default('same'); // same, different_scoring, partial
            $table->json('rule')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['source_system', 'source_item', 'component_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_mappings');
    }
};
