<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\SecurityAlert;
use App\Models\SecurityAlertActivity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SecurityAlertActivity>
 */
class SecurityAlertActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'security_alert_id' => SecurityAlert::factory(),
            'account_id' => Account::factory(),
            'action' => 'note_added',
            'note' => fake()->sentence(),
            'metadata' => null,
        ];
    }
}
