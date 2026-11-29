<?php

namespace Database\Factories;

use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'status' => TaskStatus::Todo,
            'priority' => fake()->randomElement(TicketPriority::cases()),
            'due_date' => today()->addWeek(),
        ];
    }

    /**
     * Indicate that the task is finished.
     */
    public function done(): static
    {
        return $this->state(fn (array $attributes) => ['status' => TaskStatus::Done]);
    }

    /**
     * Indicate that the task should have been finished already.
     */
    public function overdue(): static
    {
        return $this->state(fn (array $attributes) => ['due_date' => today()->subDays(3)]);
    }

    /**
     * Indicate that the task is assigned to the given user.
     */
    public function assigned(User $user): static
    {
        return $this->state(fn (array $attributes) => ['assignee_id' => $user->id]);
    }
}
