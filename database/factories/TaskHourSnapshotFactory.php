<?php

namespace Database\Factories;

use App\Models\Task;
use App\Models\TaskHourSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskHourSnapshot>
 */
class TaskHourSnapshotFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory(),
            'remaining_hours' => fake()->numberBetween(1, 16),
            'recorded_at' => now(),
        ];
    }
}
