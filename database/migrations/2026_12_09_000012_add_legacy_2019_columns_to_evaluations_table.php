<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Data carried over from the 2019 LNPT for the old-vs-new comparison:
     * the lecturer's 2019 Mod (A/B/C), their official old mark, and how many 2019 items
     * have no place in TERAS + JALUR (e.g. student counts, "usaha dan inisiatif").
     */
    public function up(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->char('legacy_mod', 1)->nullable()->after('impact_path');
            $table->decimal('legacy_mark', 6, 2)->nullable()->after('legacy_mod');
            $table->json('legacy_unmapped')->nullable()->after('legacy_mark'); // {"A-II-1.1B": 2, ...}
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropColumn(['legacy_mod', 'legacy_mark', 'legacy_unmapped']);
        });
    }
};
