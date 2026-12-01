<?php

namespace Database\Seeders;

use App\Models\PatrolCheckpoint;
use App\Models\TourPlan;
use Illuminate\Database\Seeder;

class TourPlanSeeder extends Seeder
{
    public function run(): void
    {
        $checkpoint = PatrolCheckpoint::where('code', 'GATE-QR-001')->with('route.site')->first();

        if ($checkpoint === null) {
            return;
        }

        $site = $checkpoint->route->site;
        $plan = TourPlan::firstOrCreate(
            ['tenant_id' => $site->tenant_id, 'site_id' => $site->id, 'name' => 'Gate patrol plan'],
            [
                'begin_on' => today(),
                'end_on' => today()->addYear(),
                'schedules' => [],
                'week_rest' => [7],
                'special_rest' => [],
            ]
        );
        $plan->checkpoints()->syncWithoutDetaching([$checkpoint->id]);
    }
}
