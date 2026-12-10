<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Frozen marks, written when admin publishes. Live marks are always calculated from
     * records + reviews; this snapshot keeps a published result unchanged even if rules
     * or data are edited later, and makes reports and the old-vs-new comparison cheap.
     */
    public function up(): void
    {
        Schema::create('evaluation_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('teras', 6, 2);
            $table->decimal('jalur', 6, 2);
            $table->decimal('bonus', 6, 2)->default(0);
            $table->decimal('total', 6, 2);
            $table->json('breakdown');            // per-component marks and how each was calculated
            $table->decimal('legacy_total', 6, 2)->nullable(); // official old-scheme mark (e-Appraisal), for comparison
            $table->timestamp('calculated_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluation_results');
    }
};
