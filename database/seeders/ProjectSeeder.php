<?php

namespace Database\Seeders;

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class ProjectSeeder extends Seeder
{
    /**
     * Seed a software development team with projects, milestones, tasks and discussion.
     */
    public function run(): void
    {
        $owner = User::whereRelation('role', 'slug', 'supervisor')->first() ?? User::firstOrFail();
        $developers = User::factory()->agent()->count(3)->sequence(
            ['name' => 'Dev Chan', 'email' => 'dev@example.com'],
            ['name' => 'Dev Vanna', 'email' => 'dev2@example.com'],
            ['name' => 'QA Rithy', 'email' => 'qa@example.com'],
        )->create(['department_id' => $owner->department_id]);

        $team = Team::create(['name' => 'Software Engineering', 'description' => 'Builds and maintains internal and customer-facing applications.', 'color' => 'green']);
        $team->members()->attach([...$developers->pluck('id'), $owner->id]);

        foreach ($this->projects() as $definition) {
            $this->seedProject($definition, $owner, $developers, $team);
        }
    }

    /**
     * Create one project with its milestones and tasks.
     *
     * @param  array{name: string, description: string, status: ProjectStatus, color: string, start: int, due: int, milestones: list<array{name: string, due: int, completed: bool, tasks: list<array{0: string, 1: TaskStatus, 2: TicketPriority, 3: int}>}>}  $definition
     * @param  Collection<int, User>  $developers
     */
    private function seedProject(array $definition, User $owner, Collection $developers, Team $team): void
    {
        $project = Project::create([
            'name' => $definition['name'],
            'description' => $definition['description'],
            'status' => $definition['status'],
            'color' => $definition['color'],
            'owner_id' => $owner->id,
            'team_id' => $team->id,
            'start_date' => today()->addDays($definition['start']),
            'due_date' => today()->addDays($definition['due']),
        ]);
        $project->members()->attach($developers->pluck('id'));

        $positions = [];

        foreach ($definition['milestones'] as $milestoneDefinition) {
            $milestone = $project->milestones()->make([
                'name' => $milestoneDefinition['name'],
                'due_date' => today()->addDays($milestoneDefinition['due']),
            ]);
            $milestone->completed_at = $milestoneDefinition['completed'] ? now()->subDays(max(1, -$milestoneDefinition['due'])) : null;
            $milestone->save();

            foreach ($milestoneDefinition['tasks'] as [$title, $status, $priority, $dueInDays]) {
                $task = $project->tasks()->make([
                    'title' => $title,
                    'description' => fake()->paragraph(),
                    'status' => $status,
                    'priority' => $priority,
                    'assignee_id' => $status === TaskStatus::Todo && fake()->boolean(30) ? null : $developers->random()->id,
                    'milestone_id' => $milestone->id,
                    'due_date' => today()->addDays($dueInDays),
                    'story_points' => fake()->randomElement([1, 2, 3, 5, 8]),
                    'planned_hours' => fake()->randomElement([2, 4, 6, 8, 12, 16]),
                ]);
                $task->creator()->associate($owner);
                $task->position = $positions[$status->value] = ($positions[$status->value] ?? 0) + 1;
                $task->save();

                $this->backdateHistory($task, $project->start_date, $dueInDays);
                $this->seedComments($task, $owner, $developers);
            }
        }
    }

    /**
     * Spread the task's creation, start and completion over the project's timeline, so burndown,
     * velocity and cycle time reports have a realistic history to show.
     */
    private function backdateHistory(Task $task, CarbonInterface $projectStart, int $dueInDays): void
    {
        $createdAt = now()->addDays($dueInDays - fake()->numberBetween(10, 20))->max($projectStart)->min(now()->subDay())->setTime(fake()->numberBetween(8, 17), fake()->numberBetween(0, 59));
        $doneAt = $task->status === TaskStatus::Done
            ? $createdAt->copy()->addDays(fake()->numberBetween(2, 10))->min(now()->addDays($dueInDays + fake()->numberBetween(-2, 2)))->min(now())->max($createdAt->copy()->addHour())
            : null;
        $startedAt = match ($task->status) {
            TaskStatus::Todo => null,
            TaskStatus::Done => $doneAt->copy()->subDays(fake()->numberBetween(1, 4))->max($createdAt),
            default => now()->subDays(fake()->numberBetween(1, 5))->max($createdAt),
        };

        $remaining = match ($task->status) {
            TaskStatus::Todo => $task->planned_hours,
            TaskStatus::Done => 0,
            default => round($task->planned_hours * fake()->randomElement([0.25, 0.5, 0.75])),
        };

        $task->timestamps = false;
        $task->forceFill(['created_at' => $createdAt, 'started_at' => $startedAt, 'completed_at' => $doneAt, 'remaining_hours' => $remaining, 'updated_at' => $doneAt ?? $startedAt ?? $createdAt])->saveQuietly();

        $task->hourSnapshots()->delete();
        $task->hourSnapshots()->create(['remaining_hours' => $task->planned_hours, 'recorded_at' => $createdAt]);
        if ($startedAt !== null && $task->status !== TaskStatus::Done) {
            $task->hourSnapshots()->create(['remaining_hours' => $remaining, 'recorded_at' => $startedAt->copy()->addDay()->min(now())]);
        }
        if ($doneAt !== null) {
            $task->hourSnapshots()->create(['remaining_hours' => 0, 'recorded_at' => $doneAt]);
        }
    }

    /**
     * Add a short discussion to tasks that are being worked on.
     *
     * @param  Collection<int, User>  $developers
     */
    private function seedComments(Task $task, User $owner, Collection $developers): void
    {
        if ($task->status === TaskStatus::Todo) {
            return;
        }

        $messages = match ($task->status) {
            TaskStatus::InProgress => ['Started on this, will push a draft branch today.', 'Any blockers? Let me know if you need a hand.'],
            TaskStatus::InReview => ['PR is up, ready for review.', 'Left a couple of comments, looks good otherwise.'],
            TaskStatus::Done => ['Merged and deployed to staging.', 'Verified on staging, closing this out.'],
        };

        $authors = [$task->assignee ?? $developers->first(), $owner];

        foreach ($messages as $index => $body) {
            $comment = $task->comments()->make(['body' => $body]);
            $comment->author()->associate($authors[$index]);
            $comment->save();
        }
    }

    /**
     * The sample software development projects.
     *
     * Dates are given as days relative to today.
     *
     * @return list<array{name: string, description: string, status: ProjectStatus, color: string, start: int, due: int, milestones: list<array{name: string, due: int, completed: bool, tasks: list<array{0: string, 1: TaskStatus, 2: TicketPriority, 3: int}>}>}>
     */
    private function projects(): array
    {
        return [
            [
                'name' => 'Customer Portal v2',
                'description' => 'Rebuild the customer self-service portal with a modern UI, SSO login and live ticket tracking.',
                'status' => ProjectStatus::Active,
                'color' => 'blue',
                'start' => -45,
                'due' => 30,
                'milestones' => [
                    ['name' => 'Design sign-off', 'due' => -20, 'completed' => true, 'tasks' => [
                        ['Write product requirements document', TaskStatus::Done, TicketPriority::High, -35],
                        ['Create wireframes for ticket pages', TaskStatus::Done, TicketPriority::Medium, -28],
                        ['Review UI mockups with stakeholders', TaskStatus::Done, TicketPriority::Medium, -21],
                    ]],
                    ['name' => 'Beta release', 'due' => 7, 'completed' => false, 'tasks' => [
                        ['Implement SSO login with Azure AD', TaskStatus::Done, TicketPriority::High, -5],
                        ['Build ticket list and detail pages', TaskStatus::InReview, TicketPriority::High, 2],
                        ['Add file upload to ticket replies', TaskStatus::InProgress, TicketPriority::Medium, 4],
                        ['Fix session timeout redirect loop', TaskStatus::InProgress, TicketPriority::Critical, -2],
                        ['Write end-to-end tests for login flow', TaskStatus::Todo, TicketPriority::Medium, 6],
                    ]],
                    ['name' => 'General availability', 'due' => 30, 'completed' => false, 'tasks' => [
                        ['Load test the API with 1,000 concurrent users', TaskStatus::Todo, TicketPriority::High, 20],
                        ['Prepare release notes and user guide', TaskStatus::Todo, TicketPriority::Low, 27],
                        ['Set up production monitoring and alerts', TaskStatus::Todo, TicketPriority::Medium, 25],
                    ]],
                ],
            ],
            [
                'name' => 'CI/CD Pipeline Migration',
                'description' => 'Move builds from the legacy Jenkins server to GitHub Actions with automated deployments.',
                'status' => ProjectStatus::Completed,
                'color' => 'green',
                'start' => -90,
                'due' => -10,
                'milestones' => [
                    ['name' => 'Pipelines migrated', 'due' => -40, 'completed' => true, 'tasks' => [
                        ['Port unit test jobs to GitHub Actions', TaskStatus::Done, TicketPriority::High, -60],
                        ['Cache Composer and npm dependencies', TaskStatus::Done, TicketPriority::Medium, -50],
                    ]],
                    ['name' => 'Automated deployments', 'due' => -12, 'completed' => true, 'tasks' => [
                        ['Deploy to staging on every merge to main', TaskStatus::Done, TicketPriority::High, -25],
                        ['Add manual approval step for production', TaskStatus::Done, TicketPriority::Medium, -15],
                        ['Decommission Jenkins server', TaskStatus::Done, TicketPriority::Low, -11],
                    ]],
                ],
            ],
            [
                'name' => 'Mobile Help Desk App',
                'description' => 'A Flutter app so staff can raise and follow tickets from their phones, with push notifications.',
                'status' => ProjectStatus::Planning,
                'color' => 'purple',
                'start' => 14,
                'due' => 120,
                'milestones' => [
                    ['name' => 'Discovery', 'due' => 30, 'completed' => false, 'tasks' => [
                        ['Interview field staff about mobile needs', TaskStatus::InProgress, TicketPriority::Medium, 10],
                        ['Evaluate Flutter vs React Native', TaskStatus::Todo, TicketPriority::High, 21],
                        ['Design REST API endpoints for mobile', TaskStatus::Todo, TicketPriority::Medium, 28],
                    ]],
                ],
            ],
            [
                'name' => 'API Security Hardening',
                'description' => 'Address findings from the external penetration test: rate limiting, token rotation and audit logging.',
                'status' => ProjectStatus::OnHold,
                'color' => 'red',
                'start' => -30,
                'due' => 15,
                'milestones' => [
                    ['name' => 'Critical findings fixed', 'due' => -3, 'completed' => false, 'tasks' => [
                        ['Add rate limiting to public API routes', TaskStatus::Done, TicketPriority::Critical, -14],
                        ['Rotate API tokens every 90 days', TaskStatus::InReview, TicketPriority::High, -4],
                        ['Log all admin actions to the audit trail', TaskStatus::Todo, TicketPriority::High, -1],
                        ['Upgrade outdated dependencies flagged by audit', TaskStatus::Todo, TicketPriority::Medium, 10],
                    ]],
                ],
            ],
        ];
    }
}
