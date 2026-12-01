<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['sos_alerts', 'jwm_device_events'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('guard_id')->nullable()->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tables = ['sos_alerts', 'jwm_device_events'];
        foreach ($tables as $tableName) {
            if (DB::table($tableName)->whereNull('guard_id')->exists()) {
                throw new RuntimeException('Unidentified SOS records require a nullable guard_id.');
            }
        }

        foreach ($tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('guard_id')->nullable(false)->change();
            });
        }
    }
};
