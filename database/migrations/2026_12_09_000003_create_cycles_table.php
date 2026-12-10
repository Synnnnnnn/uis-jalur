<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A cycle (kitaran penilaian) is one round of LNPT, e.g. "LNPT 2026".
     * Each cycle uses exactly one scoring scheme. Submission windows are real columns
     * (not JSON) so they can be queried and validated; tunable scoring policies live in settings.
     */
    public function up(): void
    {
        Schema::create('cycles', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('scheme', 40);                 // teras_jalur_2026 (later maybe lnpt_2019)
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20)->default('draft'); // draft, open, closed

            $table->dateTime('pyd_opens_at')->nullable();
            $table->dateTime('pyd_closes_at')->nullable();
            $table->dateTime('pp1_opens_at')->nullable();
            $table->dateTime('pp1_closes_at')->nullable();
            $table->dateTime('pp2_opens_at')->nullable();
            $table->dateTime('pp2_closes_at')->nullable();

            $table->json('settings')->nullable();         // bonus_enabled, min_policy, index_policy, ...
            $table->timestamps();

            $table->index(['scheme', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cycles');
    }
};
