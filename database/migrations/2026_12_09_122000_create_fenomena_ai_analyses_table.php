<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('fenomena_ai_analyses', function (Blueprint $table) {
            $table->id();
            $table->string('kbli', 30);
            $table->string('type', 30);
            $table->smallInteger('year');
            $table->tinyInteger('quarter');
            $table->unsignedBigInteger('period_id');
            $table->unsignedBigInteger('period_before_id')->nullable();
            $table->unsignedBigInteger('region_id');
            $table->string('row_key', 50);
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('sector_id')->nullable();
            $table->unsignedBigInteger('subsector_id')->nullable();
            $table->string('metric', 20);
            $table->double('growth_value')->nullable();
            $table->string('fenomena_hash', 64);
            $table->string('analysis_mode', 20)->default('basic');
            $table->string('status', 40);
            $table->string('direction', 20)->nullable();
            $table->string('result_label', 80);
            $table->boolean('context_match')->nullable();
            $table->text('recommendation')->nullable();
            $table->string('model_used', 60)->nullable();
            $table->uuid('analyzed_by')->nullable();
            $table->timestamps();

            $table->unique(['period_id', 'region_id', 'row_key', 'metric'], 'fenomena_ai_unique_slot');
            $table->index(['period_id', 'region_id'], 'fenomena_ai_period_region_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fenomena_ai_analyses');
    }
};
