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
        Schema::create('orchestra_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('run_id')->index();
            $table->uuid('user_id')->index();
            $table->unsignedBigInteger('region_id');
            $table->unsignedBigInteger('period_id');
            $table->string('type', 30);
            $table->string('mode', 20);
            $table->unsignedInteger('items_count')->default(0);
            $table->unsignedInteger('ai_items_count')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'region_id', 'mode', 'created_at'], 'orchestra_usage_quota_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orchestra_usage_logs');
    }
};
