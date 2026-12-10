<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each evaluator decision is its own row, so PP1's and PP2's views are both kept.
     * Final value = PP2's row if present, otherwise PP1's (PP2 has the final say).
     *
     * record_reviews:    valid/invalid + optional 1..5 score for one record, made under one component.
     *                    Usually that is the record's own component, but some components score
     *                    another component's records (II-B rates II-A's supervision records,
     *                    IV-B rates IV-A's, J2-B2 rates J2-B1's), so one record can have one
     *                    review per component per stage.
     * component_reviews: decisions about a whole component: "no records, confirmed",
     *                    an overall score (J2-A2 impact), or an approved bonus (stage = admin).
     */
    public function up(): void
    {
        Schema::create('record_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('component_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->string('stage', 10);                      // pp1, pp2
            $table->string('status', 10);                     // valid, invalid
            $table->unsignedTinyInteger('score')->nullable(); // 1..5 for rubric components
            $table->text('note')->nullable();                 // required when invalid or when PP2 changes PP1's decision
            $table->timestamps();

            $table->unique(['record_id', 'component_id', 'stage']);
        });

        Schema::create('component_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('component_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->string('stage', 10);                      // pp1, pp2, admin
            $table->boolean('empty_confirmed')->default(false);
            $table->decimal('overall_score', 5, 2)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['evaluation_id', 'component_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('component_reviews');
        Schema::dropIfExists('record_reviews');
    }
};
