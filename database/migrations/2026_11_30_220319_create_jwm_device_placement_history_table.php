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
        Schema::create('jwm_device_placement_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jwm_device_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('ended_at')->comment('UTC end of the previous placement, exclusive');
            $table->index(['jwm_device_id', 'ended_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('jwm_device_placement_history');
    }
};
