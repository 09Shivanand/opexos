<?php

namespace Database\Factories;

use App\Modules\Organization\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Organization> */
class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('ORG-###??')),
            'name' => fake()->company(),
            'industry_code' => 'other',
            'status' => Organization::STATUS_ACTIVE,
        ];
    }
}
