<?php

use App\Enums\TaskStatus;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\TaskAssigned;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

test('members only see the projects they belong to', function () {
    $agent = Sanctum::actingAs(User::factory()->agent()->create());
    $mine = Project::factory()->active()->withMembers($agent)->create();
    Project::factory()->active()->create();
    Task::factory()->for($mine)->done()->create();
    Task::factory()->for($mine)->create();

    $this->getJson(route('api.v1.projects.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine->id)
        ->assertJsonPath('data.0.progress', 50)
        ->assertJsonPath('data.0.task_counts.total', 2)
        ->assertJsonPath('data.0.abilities.work', true)
        ->assertJsonStructure(['data', 'links', 'meta']);
});

test('the project list can be filtered by status', function () {
    $manager = Sanctum::actingAs(User::factory()->supervisor()->create());
    $open = Project::factory()->active()->create();
    $closed = Project::factory()->completed()->create();

    $this->getJson(route('api.v1.projects.index'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $open->id);
    $this->getJson(route('api.v1.projects.index', ['filter' => 'closed']))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $closed->id);
    $this->getJson(route('api.v1.projects.index', ['filter' => 'all']))->assertJsonCount(2, 'data');
});

test('people without project permissions cannot list projects', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.projects.index'))->assertForbidden();
});

test('a project shows its members and milestones', function () {
    $agent = Sanctum::actingAs(User::factory()->agent()->create());
    $project = Project::factory()->active()->withMembers($agent)->create();
    $milestone = Milestone::factory()->for($project)->create();
    Task::factory()->for($project)->for($milestone)->done()->create();

    $this->getJson(route('api.v1.projects.show', $project))
        ->assertOk()
        ->assertJsonPath('data.owner.id', $project->owner_id)
        ->assertJsonPath('data.members.0.id', $agent->id)
        ->assertJsonPath('data.milestones.0.id', $milestone->id)
        ->assertJsonPath('data.milestones.0.progress', 100);
});

test('outsiders cannot see a project or its tasks', function () {
    Sanctum::actingAs(User::factory()->agent()->create());
    $project = Project::factory()->active()->create();
    $task = Task::factory()->for($project)->create();

    $this->getJson(route('api.v1.projects.show', $project))->assertForbidden();
    $this->getJson(route('api.v1.projects.tasks.index', $project))->assertForbidden();
    $this->getJson(route('api.v1.tasks.show', $task))->assertForbidden();
});

test('project tasks can be listed and filtered', function () {
    $agent = Sanctum::actingAs(User::factory()->agent()->create());
    $project = Project::factory()->active()->withMembers($agent)->create();
    $assigned = Task::factory()->for($project)->assigned($agent)->create(['title' => 'Write the API']);
    Task::factory()->for($project)->done()->create();

    $this->getJson(route('api.v1.projects.tasks.index', $project))->assertOk()->assertJsonCount(2, 'data');
    $this->getJson(route('api.v1.projects.tasks.index', [$project, 'assignee' => 'me']))
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $assigned->id)
        ->assertJsonPath('data.0.assignee.id', $agent->id);
    $this->getJson(route('api.v1.projects.tasks.index', [$project, 'status' => 'done']))->assertJsonCount(1, 'data');
    $this->getJson(route('api.v1.projects.tasks.index', [$project, 'search' => 'API']))->assertJsonCount(1, 'data');
    $this->getJson(route('api.v1.projects.tasks.index', [$project, 'status' => 'nope']))->assertUnprocessable();
});

test('my tasks lists open work assigned to me across projects', function () {
    $agent = Sanctum::actingAs(User::factory()->agent()->create());
    $first = Project::factory()->active()->withMembers($agent)->create();
    $second = Project::factory()->active()->withMembers($agent)->create();
    Task::factory()->for($first)->assigned($agent)->create();
    Task::factory()->for($second)->assigned($agent)->create();
    Task::factory()->for($second)->assigned($agent)->done()->create();
    Task::factory()->for($first)->create();

    $this->getJson(route('api.v1.tasks.mine', ['open' => 1]))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data' => [['project' => ['id', 'name']]]]);
});

test('members can add a task and the assignee is notified', function () {
    Notification::fake();
    $agent = Sanctum::actingAs(User::factory()->agent()->create());
    $teammate = User::factory()->agent()->create();
    $project = Project::factory()->active()->withMembers([$agent, $teammate])->create();

    $this->postJson(route('api.v1.projects.tasks.store', $project), [
        'title' => 'Ship the mobile app',
        'priority' => 'high',
        'assignee_id' => $teammate->id,
        'planned_hours' => 6,
    ])
        ->assertCreated()
        ->assertJsonPath('data.title', 'Ship the mobile app')
        ->assertJsonPath('data.status', 'todo')
        ->assertJsonPath('data.remaining_hours', 6)
        ->assertJsonPath('data.creator.id', $agent->id);

    Notification::assertSentTo($teammate, TaskAssigned::class);
});

test('tasks can only be assigned to project members', function () {
    $agent = Sanctum::actingAs(User::factory()->agent()->create());
    $project = Project::factory()->active()->withMembers($agent)->create();

    $this->postJson(route('api.v1.projects.tasks.store', $project), [
        'title' => 'Nope',
        'assignee_id' => User::factory()->agent()->create()->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('assignee_id');
});

test('finishing a task through the api burns down its hours', function () {
    $agent = Sanctum::actingAs(User::factory()->agent()->create());
    $project = Project::factory()->active()->withMembers($agent)->create();
    $task = Task::factory()->for($project)->create(['planned_hours' => 4, 'remaining_hours' => 4]);

    $this->patchJson(route('api.v1.tasks.update', $task), ['status' => 'done'])
        ->assertOk()
        ->assertJsonPath('data.status', 'done')
        ->assertJsonPath('data.remaining_hours', 0);

    expect($task->fresh()->completed_at)->not->toBeNull();
});

test('tasks of completed projects are read-only', function () {
    $agent = Sanctum::actingAs(User::factory()->agent()->create());
    $project = Project::factory()->completed()->withMembers($agent)->create();
    $task = Task::factory()->for($project)->create();

    $this->patchJson(route('api.v1.tasks.update', $task), ['status' => 'done'])->assertForbidden();
    $this->postJson(route('api.v1.tasks.comments.store', $task), ['body' => 'Hi'])->assertForbidden();
    expect($task->fresh()->status)->toBe(TaskStatus::Todo);
});

test('members can discuss a task', function () {
    $agent = Sanctum::actingAs(User::factory()->agent()->create());
    $project = Project::factory()->active()->withMembers($agent)->create();
    $task = Task::factory()->for($project)->create();
    TaskComment::factory()->for($task)->create();

    $this->postJson(route('api.v1.tasks.comments.store', $task), ['body' => 'On it.'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'On it.')
        ->assertJsonPath('data.author.id', $agent->id);

    $this->getJson(route('api.v1.tasks.comments.index', $task))->assertOk()->assertJsonCount(2, 'data');
});

test('only the project owner, managers or the creator can delete a task', function () {
    $agent = Sanctum::actingAs(User::factory()->agent()->create());
    $project = Project::factory()->active()->withMembers($agent)->create();
    $someoneElses = Task::factory()->for($project)->create();
    $own = Task::factory()->for($project)->create(['creator_id' => $agent->id]);

    $this->deleteJson(route('api.v1.tasks.destroy', $someoneElses))->assertForbidden();
    $this->deleteJson(route('api.v1.tasks.destroy', $own))->assertNoContent();
    expect(Task::find($own->id))->toBeNull();
});
