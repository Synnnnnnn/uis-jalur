<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One evaluation = one PYD in one cycle.
     * PP1/PP2 are assigned per evaluation (by HR; admin stands in for now), so the same person
     * can be PYD on their own evaluation and PP1 on someone else's.
     * grade/position are snapshots: they stay as they were for this cycle even if HR data changes later.
     */
    public function up(): void
    {
        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cycle_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();     // the PYD
            $table->foreignId('pp1_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('pp2_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('grade', 10)->nullable();
            $table->string('position')->nullable();
            $table->string('jalur', 5)->nullable();                // J1..J4, chosen by the PYD
            $table->decimal('teaching_target', 5, 1)->nullable();  // I-A target hours, within the jalur range
            $table->char('impact_path', 1)->nullable();            // J2-A2 path A or B

            $table->string('status', 20)->default('draft');        // draft, submitted, pp1_done, pp2_done, published
            $table->timestamp('declared_at')->nullable();          // PYD ticked the declaration
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('pp1_submitted_at')->nullable();
            $table->timestamp('pp2_submitted_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cycle_id', 'user_id']);
            $table->index(['cycle_id', 'status']);
            $table->index('pp1_id');
            $table->index('pp2_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluations');
    }
};
