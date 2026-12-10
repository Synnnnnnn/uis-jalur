<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rubric definition, seeded from the prototype's config.json (31 components for TERAS + JALUR).
     * Rules live here as data so weights/targets can change without code changes.
     */
    public function up(): void
    {
        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('scheme', 40);
            $table->string('code', 20);                   // I-A, II-B, J2-A1, B-III ...
            $table->string('group_code', 10);             // I..V (TERAS), J1..J4 (JALUR), B (bonus)
            $table->string('title');
            $table->string('method', 20);                 // teach, quality, avg, ubp, research, output, pubquality, cpd, grant, impact, pubcount, pubindex, bonus
            $table->json('weights_by_grade');             // {"DK41": 6, "DK45": 6, ...}
            $table->unsignedTinyInteger('minimum_records')->default(0);
            $table->string('shares_records_of', 20)->nullable(); // e.g. II-B is scored on II-A's records
            $table->json('fields')->nullable();           // input fields the PYD fills per record
            $table->json('criteria')->nullable();         // fixed criteria rows (I-C, V-A)
            $table->json('rubric')->nullable();           // score 1..5 descriptors
            $table->json('grade_indicators')->nullable();
            $table->text('help')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['scheme', 'code']);
            $table->index(['scheme', 'group_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('components');
    }
};
