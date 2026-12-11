<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The LNPT 2019 import and its old-vs-new gap report are out of scope: remove the
     * crosswalk table and the columns only they used.
     */
    public function up(): void
    {
        Schema::dropIfExists('import_mappings');

        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropColumn(['legacy_mod', 'legacy_mark', 'legacy_unmapped']);
        });

        Schema::table('evaluation_results', function (Blueprint $table) {
            $table->dropColumn('legacy_total');
        });
    }

    public function down(): void
    {
        Schema::table('evaluation_results', function (Blueprint $table) {
            $table->decimal('legacy_total', 6, 2)->nullable()->after('breakdown');
        });

        Schema::table('evaluations', function (Blueprint $table) {
            $table->char('legacy_mod', 1)->nullable()->after('impact_path');
            $table->decimal('legacy_mark', 6, 2)->nullable()->after('legacy_mod');
            $table->json('legacy_unmapped')->nullable()->after('legacy_mark');
        });

        Schema::create('import_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 20);
            $table->string('source_item', 50);
            $table->foreignId('component_id')->constrained()->cascadeOnDelete();
            $table->string('relation', 20)->default('same');
            $table->json('rule')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['source_system', 'source_item', 'component_id']);
        });
    }
};
