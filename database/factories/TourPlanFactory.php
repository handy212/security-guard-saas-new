<?php

namespace Database\Factories;

use App\Models\Site;
use App\Models\TourPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TourPlan>
 */
class TourPlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'begin_on' => today(),
            'end_on' => today()->addYear(),
            'schedules' => [],
            'week_rest' => [],
            'special_rest' => [],
        ];
    }

    public function forSite(Site $site): static
    {
        return $this->state(['site_id' => $site->id, 'tenant_id' => $site->tenant_id]);
    }
}
