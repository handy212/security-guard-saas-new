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
        Schema::create('tour_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->date('begin_on');
            $table->date('end_on');
            $table->json('schedules');
            $table->json('week_rest');
            $table->json('special_rest');
            $table->timestamps();
        });

        Schema::create('patrol_checkpoint_tour_plan', function (Blueprint $table) {
            $table->foreignId('tour_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patrol_checkpoint_id')->constrained()->cascadeOnDelete();
            $table->primary(['tour_plan_id', 'patrol_checkpoint_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patrol_checkpoint_tour_plan');
        Schema::dropIfExists('tour_plans');
    }
};
