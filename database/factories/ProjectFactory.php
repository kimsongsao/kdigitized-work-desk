<?php

namespace Database\Factories;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->catchPhrase(),
            'description' => fake()->paragraph(),
            'status' => ProjectStatus::Planning,
            'color' => fake()->randomElement(Team::Colors),
            'owner_id' => User::factory()->supervisor(),
            'start_date' => today(),
            'due_date' => today()->addMonth(),
        ];
    }

    /**
     * Indicate that work on the project has started.
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ProjectStatus::Active]);
    }

    /**
     * Indicate that the project has been delivered.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ProjectStatus::Completed]);
    }

    /**
     * Add the given users to the project's members.
     *
     * @param  iterable<User>|User  $users
     */
    public function withMembers(iterable|User $users): static
    {
        return $this->afterCreating(fn (Project $project) => $project->members()->attach(collect($users instanceof User ? [$users] : $users)->pluck('id')));
    }
}
