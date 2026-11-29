<?php

use App\Enums\Permission;
use App\Enums\TaskStatus;
use App\Models\Milestone;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TaskAssigned;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Notification;

test('members can add a task and the assignee is notified', function () {
    Notification::fake();
    $member = User::factory()->agent()->create();
    $assignee = User::factory()->agent()->create();
    $project = Project::factory()->active()->withMembers([$member, $assignee])->create();
    $milestone = Milestone::factory()->for($project)->create();

    $response = $this->actingAs($member)->post(route('projects.tasks.store', $project), [
        'title' => 'Configure firewall',
        'priority' => 'high',
        'assignee_id' => $assignee->id,
        'milestone_id' => $milestone->id,
        'due_date' => '2026-12-15',
    ]);

    $task = Task::sole();
    $response->assertRedirect(route('tasks.show', $task));
    expect($task->title)->toBe('Configure firewall')
        ->and($task->status)->toBe(TaskStatus::Todo)
        ->and($task->creator->is($member))->toBeTrue()
        ->and($task->milestone->is($milestone))->toBeTrue();
    Notification::assertSentTo($assignee, TaskAssigned::class);
    Notification::assertNotSentTo($member, TaskAssigned::class);
});

test('tasks can only be assigned to people in the project', function () {
    $project = Project::factory()->active()->create();

    $this->actingAs($project->owner)->post(route('projects.tasks.store', $project), [
        'title' => 'Configure firewall', 'assignee_id' => User::factory()->agent()->create()->id,
    ])->assertSessionHasErrors(['assignee_id' => 'Tasks can only be assigned to the project owner and members.']);
});

test('tasks cannot use a milestone of another project', function () {
    $project = Project::factory()->active()->create();

    $this->actingAs($project->owner)->post(route('projects.tasks.store', $project), [
        'title' => 'Configure firewall', 'milestone_id' => Milestone::factory()->create()->id,
    ])->assertSessionHasErrors('milestone_id');
});

test('a task can be linked to a ticket by its reference', function () {
    $project = Project::factory()->active()->create();
    $ticket = Ticket::factory()->create();

    $this->actingAs($project->owner)->post(route('projects.tasks.store', $project), [
        'title' => 'Replace switch', 'ticket' => $ticket->reference,
    ])->assertSessionHasNoErrors();

    expect(Task::sole()->ticket->is($ticket))->toBeTrue();
    $this->get(route('tickets.show', $ticket))->assertSee('Replace switch');
});

test('a task cannot be linked to a ticket the user cannot see', function () {
    $member = User::factory()->withPermissions([Permission::ProjectsView])->create();
    $project = Project::factory()->active()->withMembers($member)->create();

    $this->actingAs($member)->post(route('projects.tasks.store', $project), [
        'title' => 'Replace switch', 'ticket' => Ticket::factory()->create()->reference,
    ])->assertSessionHasErrors(['ticket_id' => 'No ticket with that number was found.']);
});

test('people outside the project cannot add tasks', function () {
    $project = Project::factory()->active()->create();

    $this->actingAs(User::factory()->agent()->create())
        ->post(route('projects.tasks.store', $project), ['title' => 'Sneaky'])
        ->assertForbidden();

    expect(Task::count())->toBe(0);
});

test('tasks of completed projects are read-only', function () {
    $project = Project::factory()->completed()->create();
    $task = Task::factory()->for($project)->create();

    $this->actingAs($project->owner)->post(route('projects.tasks.store', $project), ['title' => 'Late'])->assertForbidden();
    $this->actingAs($project->owner)->patch(route('tasks.update', $task), ['status' => 'done'])->assertForbidden();
    $this->actingAs($project->owner)->get(route('tasks.show', $task))->assertOk()->assertDontSee('Add a comment');
});

test('finishing a task records when it was completed and reopening clears it', function () {
    $project = Project::factory()->active()->create();
    $task = Task::factory()->for($project)->create();
    $this->actingAs($project->owner);

    $this->patch(route('tasks.update', $task), ['status' => 'done'])->assertRedirect(route('tasks.show', $task));
    expect($task->refresh()->completed_at)->not->toBeNull();

    $this->patch(route('tasks.update', $task), ['status' => 'todo']);
    expect($task->refresh()->completed_at)->toBeNull();
});

test('the board saves the order and status of a column', function () {
    $project = Project::factory()->active()->create();
    [$first, $second] = Task::factory()->count(2)->for($project)->create();

    $this->actingAs($project->owner)
        ->patchJson(route('projects.board.update', $project), ['status' => 'in_progress', 'tasks' => [$second->id, $first->id]])
        ->assertOk()
        ->assertJsonPath('progress', 0);

    expect($second->refresh())->status->toBe(TaskStatus::InProgress)->position->toBe(0)
        ->and($first->refresh())->status->toBe(TaskStatus::InProgress)->position->toBe(1);
});

test('the board cannot move tasks of another project', function () {
    $project = Project::factory()->active()->create();
    $foreignTask = Task::factory()->create();

    $this->actingAs($project->owner)
        ->patchJson(route('projects.board.update', $project), ['status' => 'done', 'tasks' => [$foreignTask->id]])
        ->assertJsonValidationErrors('tasks.0');

    expect($foreignTask->refresh()->status)->toBe(TaskStatus::Todo);
});

test('the board shows each task in its status column', function () {
    $project = Project::factory()->active()->create();
    Task::factory()->for($project)->create(['title' => 'Waiting task']);
    Task::factory()->for($project)->done()->create(['title' => 'Finished task']);

    $this->actingAs($project->owner)->get(route('projects.board', $project))
        ->assertOk()
        ->assertSeeInOrder(['To Do', 'Waiting task', 'Done', 'Finished task']);
});

test('the task list can be filtered to overdue tasks', function () {
    $project = Project::factory()->active()->create();
    Task::factory()->for($project)->overdue()->create(['title' => 'Late task']);
    Task::factory()->for($project)->create(['title' => 'On time task']);
    Task::factory()->for($project)->overdue()->done()->create(['title' => 'Late but done']);

    $this->actingAs($project->owner)->get(route('projects.tasks.index', [$project, 'overdue' => 1]))
        ->assertSee('Late task')
        ->assertDontSee('On time task')
        ->assertDontSee('Late but done');
});

test('members can comment on tasks', function () {
    $member = User::factory()->agent()->create();
    $task = Task::factory()->for(Project::factory()->active()->withMembers($member))->create();

    $this->actingAs($member)->post(route('tasks.comments.store', $task), ['body' => 'Cables ordered.'])
        ->assertRedirect(route('tasks.show', $task).'#comments');

    expect($task->comments()->sole())->body->toBe('Cables ordered.')->user_id->toBe($member->id);
});

test('comments need a body', function () {
    $project = Project::factory()->active()->create();

    $this->actingAs($project->owner)
        ->post(route('tasks.comments.store', Task::factory()->for($project)->create()), [])
        ->assertSessionHasErrors('body');
});

test('only managers and the creator can delete a task', function () {
    $creator = User::factory()->agent()->create();
    $member = User::factory()->agent()->create();
    $project = Project::factory()->active()->withMembers([$creator, $member])->create();
    $task = Task::factory()->for($project)->create(['creator_id' => $creator->id]);

    $this->actingAs($member)->delete(route('tasks.destroy', $task))->assertForbidden();
    $this->actingAs($creator)->delete(route('tasks.destroy', $task))->assertRedirect(route('projects.board', $project));

    $this->assertModelMissing($task);
});

test('the owner can plan milestones and mark them reached', function () {
    $project = Project::factory()->create();
    $this->actingAs($project->owner);

    $this->post(route('projects.milestones.store', $project), ['name' => 'Pilot live', 'due_date' => '2026-12-20'])
        ->assertRedirect(route('projects.milestones.index', $project));
    $milestone = $project->milestones()->sole();

    $this->patch(route('milestones.update', $milestone), ['completed' => 1]);

    expect($milestone->refresh())->name->toBe('Pilot live')->completed_at->not->toBeNull();
});

test('members cannot change milestones', function () {
    $member = User::factory()->agent()->create();
    $project = Project::factory()->withMembers($member)->create();

    $this->actingAs($member)->post(route('projects.milestones.store', $project), ['name' => 'Mine'])->assertForbidden();
});

test('deleting a milestone keeps its tasks', function () {
    $milestone = Milestone::factory()->create();
    $task = Task::factory()->for($milestone->project)->create(['milestone_id' => $milestone->id]);

    $this->actingAs($milestone->project->owner)->delete(route('milestones.destroy', $milestone));

    expect($task->refresh()->milestone_id)->toBeNull();
});

test('tasks of another organization are not found', function () {
    $foreign = app(Tenancy::class)->runAs(Organization::factory()->create(), fn () => Task::factory()->create());

    $this->actingAs(User::factory()->admin()->create())->get(route('tasks.show', $foreign))->assertNotFound();
});

test('the dashboard lists my open project tasks', function () {
    $agent = User::factory()->agent()->create();
    $project = Project::factory()->active()->withMembers($agent)->create();
    Task::factory()->for($project)->assigned($agent)->create(['title' => 'My open task']);
    Task::factory()->for($project)->assigned($agent)->done()->create(['title' => 'My finished task']);

    $this->actingAs($agent)->get(route('dashboard'))
        ->assertSee('My open task')
        ->assertDontSee('My finished task');
});

test('opening a task notification goes to the task', function () {
    $assignee = User::factory()->agent()->create();
    $project = Project::factory()->active()->withMembers($assignee)->create();
    $task = Task::factory()->for($project)->create();
    $assignee->notify(new TaskAssigned($task, $project->owner));

    $this->actingAs($assignee)
        ->get(route('notifications.show', $assignee->notifications()->sole()->id))
        ->assertRedirect(route('tasks.show', $task));
});

test('the project planning pages render', function (string $route) {
    $project = Project::factory()->active()->create();
    $milestone = Milestone::factory()->for($project)->create();
    $task = Task::factory()->for($project)->create(['milestone_id' => $milestone->id]);
    $ticket = Ticket::factory()->create();

    $url = match ($route) {
        'projects.create' => route('projects.create'),
        'projects.edit' => route('projects.edit', $project),
        'projects.milestones.index' => route('projects.milestones.index', $project),
        'projects.tasks.create' => route('projects.tasks.create', [$project, 'ticket' => $ticket->id]),
        'tasks.edit' => route('tasks.edit', $task),
    };

    $this->actingAs(User::factory()->supervisor()->create())->get($url)->assertOk();
})->with(['projects.create', 'projects.edit', 'projects.milestones.index', 'projects.tasks.create', 'tasks.edit']);

test('starting work stamps the start time, which survives until the task goes back to to do', function () {
    $project = Project::factory()->active()->create();
    $task = Task::factory()->for($project)->create();

    $this->travelTo(now()->startOfMinute());
    $task->update(['status' => TaskStatus::InProgress]);
    $startedAt = $task->started_at;

    $this->travel(2)->days();
    $task->update(['status' => TaskStatus::Done]);

    expect($startedAt)->not->toBeNull()
        ->and($task->fresh()->started_at->equalTo($startedAt))->toBeTrue();

    $task->update(['status' => TaskStatus::Todo]);

    expect($task->fresh())->started_at->toBeNull()->completed_at->toBeNull();
});

test('tasks can be sized with story points', function () {
    $project = Project::factory()->active()->create();
    $task = Task::factory()->for($project)->create();

    $this->actingAs($project->owner)->patch(route('tasks.update', $task), ['story_points' => 5])->assertSessionHasNoErrors();
    expect($task->fresh()->story_points)->toBe(5);

    $this->actingAs($project->owner)->patch(route('tasks.update', $task), ['story_points' => 101])->assertSessionHasErrors('story_points');
});

test('remaining hours start at the planned hours, drop to zero when done and return to the plan when reopened', function () {
    $project = Project::factory()->active()->create();

    $this->actingAs($project->owner)->post(route('projects.tasks.store', $project), ['title' => 'Migrate DNS', 'planned_hours' => 6]);
    $task = Task::sole();
    expect($task->remaining_hours)->toBe(6.0);

    $this->actingAs($project->owner)->patch(route('tasks.update', $task), ['remaining_hours' => 2.5]);
    expect($task->fresh()->remaining_hours)->toBe(2.5);

    $task->update(['status' => TaskStatus::Done]);
    expect($task->fresh()->remaining_hours)->toBe(0.0);

    $task->update(['status' => TaskStatus::Todo]);
    expect($task->fresh()->remaining_hours)->toBe(6.0)
        ->and($task->hourSnapshots()->pluck('remaining_hours')->all())->toBe([6.0, 2.5, 0.0, 6.0]);
});

test('hours are validated', function () {
    $project = Project::factory()->active()->create();
    $task = Task::factory()->for($project)->create();

    $this->actingAs($project->owner)->patch(route('tasks.update', $task), ['planned_hours' => -1, 'remaining_hours' => 'lots'])
        ->assertSessionHasErrors(['planned_hours', 'remaining_hours']);
});
