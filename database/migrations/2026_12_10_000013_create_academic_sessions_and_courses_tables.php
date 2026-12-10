<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference data copied from SP3 (export + import, not a live link):
 *
 * academic_sessions: one row per session code per programme type, as in SP3. The same code
 *                    (e.g. 261) can have different dates for Diploma and ASASI, so the pair is unique.
 * courses:           the course catalogue, so lecturers pick "TDCS1023 ..." instead of typing it.
 *
 * Records still store the session code and course text as plain values, so editing or
 * deleting a session or course here never changes a lecturer's submitted LNPT.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);                     // e.g. 261, 262, 2261
            $table->string('academic_year', 50)->nullable(); // e.g. 2026/2027
            $table->unsignedTinyInteger('term')->nullable();  // semester 1, 2, 3
            $table->string('programme_type', 100)->default('');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();

            $table->unique(['code', 'programme_type']);
            $table->index(['start_date', 'end_date']);
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();          // e.g. TDCS1023
            $table->string('name');
            $table->unsignedTinyInteger('credit_hours')->nullable();
            $table->foreignId('faculty_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courses');
        Schema::dropIfExists('academic_sessions');
    }
};
