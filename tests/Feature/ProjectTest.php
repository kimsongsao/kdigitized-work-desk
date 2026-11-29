<?php

use App\Enums\Permission;
use App\Enums\ProjectStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Policies\ProjectPolicy;
use App\Support\Tenancy;

test('supervisors can create a project with an owner and members', function () {
    $supervisor = User::factory()->supervisor()->create();
    $owner = User::factory()->agent()->create();
    $member = User::factory()->agent()->create();

    $response = $this->actingAs($supervisor)->post(route('projects.store'), [
        'name' => 'Office 365 migration',
        'description' => 'Move every mailbox.',
        'status' => 'active',
        'color' => 'green',
        'owner_id' => $owner->id,
        'start_date' => '2026-12-01',
        'due_date' => '2027-02-01',
        'members' => [$member->id],
    ]);

    $project = Project::sole();
    $response->assertRedirect(route('projects.show', $project));
    expect($project->name)->toBe('Office 365 migration')
        ->and($project->status)->toBe(ProjectStatus::Active)
        ->and($project->owner->is($owner))->toBeTrue()
        ->and($project->members->pluck('id')->sort()->values()->all())->toBe(collect([$owner->id, $member->id])->sort()->values()->all());
});

test('creating a project validates its fields', function () {
    $this->actingAs(User::factory()->supervisor()->create())
        ->post(route('projects.store'), ['start_date' => '2027-01-10', 'due_date' => '2027-01-01'])
        ->assertSessionHasErrors(['name', 'color', 'owner_id', 'due_date']);
});

test('people without project permissions cannot be owners or members', function () {
    $requester = User::factory()->create();

    $this->actingAs(User::factory()->supervisor()->create())->post(route('projects.store'), [
        'name' => 'Rollout', 'color' => 'blue', 'owner_id' => $requester->id, 'members' => [$requester->id],
    ])->assertSessionHasErrors([
        'owner_id' => 'The selected person cannot work on projects.',
        'members.0' => 'The selected person cannot work on projects.',
    ]);
});

test('projects cannot start as completed', function () {
    $this->actingAs($supervisor = User::factory()->supervisor()->create())->post(route('projects.store'), [
        'name' => 'Rollout', 'color' => 'blue', 'owner_id' => $supervisor->id, 'status' => 'completed',
    ])->assertSessionHasErrors('status');
});

test('agents only see the projects they belong to', function () {
    $agent = User::factory()->agent()->create();
    $mine = Project::factory()->withMembers($agent)->create(['name' => 'Network refresh']);
    $other = Project::factory()->create(['name' => 'Printer replacement']);

    $this->actingAs($agent)->get(route('projects.index'))
        ->assertOk()
        ->assertSee($mine->name)
        ->assertDontSee($other->name);
    $this->actingAs($agent)->get(route('projects.show', $mine))->assertOk();
    $this->actingAs($agent)->get(route('projects.show', $other))->assertForbidden();
});

test('requesters cannot open projects', function () {
    $this->actingAs(User::factory()->create())->get(route('projects.index'))->assertForbidden();
});

test('agents cannot start projects', function () {
    $agent = User::factory()->agent()->create();

    $this->actingAs($agent)->post(route('projects.store'), [
        'name' => 'Rollout', 'color' => 'blue', 'owner_id' => $agent->id,
    ])->assertForbidden();

    expect(Project::count())->toBe(0);
});

test('the project policy grants each ability to the right people', function (string $who, array $expected) {
    $owner = User::factory()->agent()->create();
    $member = User::factory()->agent()->create();
    $project = Project::factory()->withMembers($member)->create(['owner_id' => $owner->id]);

    $user = match ($who) {
        'manager' => User::factory()->withPermissions([Permission::ProjectsManage])->create(),
        'owner' => $owner,
        'member' => $member,
        'outsider' => User::factory()->agent()->create(),
        'member without permission' => tap(User::factory()->create(), fn (User $user) => $project->members()->attach($user)),
    };
    $policy = new ProjectPolicy;

    expect([
        'view' => $policy->view($user, $project),
        'update' => $policy->update($user, $project),
        'delete' => $policy->delete($user, $project),
        'work' => $policy->work($user, $project),
    ])->toBe($expected);
})->with([
    'manager' => ['manager', ['view' => true, 'update' => true, 'delete' => true, 'work' => true]],
    'owner' => ['owner', ['view' => true, 'update' => true, 'delete' => false, 'work' => true]],
    'member' => ['member', ['view' => true, 'update' => false, 'delete' => false, 'work' => true]],
    'outsider' => ['outsider', ['view' => false, 'update' => false, 'delete' => false, 'work' => false]],
    'member without permission' => ['member without permission', ['view' => false, 'update' => false, 'delete' => false, 'work' => false]],
]);

test('the owner can edit the project but members cannot', function () {
    $owner = User::factory()->agent()->create();
    $member = User::factory()->agent()->create();
    $project = Project::factory()->withMembers([$owner, $member])->create(['owner_id' => $owner->id]);
    $payload = ['name' => 'Renamed', 'color' => 'red', 'owner_id' => $owner->id, 'members' => [$member->id]];

    $this->actingAs($member)->patch(route('projects.update', $project), $payload)->assertForbidden();
    $this->actingAs($owner)->patch(route('projects.update', $project), $payload)->assertRedirect(route('projects.show', $project));

    expect($project->refresh()->name)->toBe('Renamed');
});

test('a project moves through its lifecycle and records when it was completed', function () {
    $project = Project::factory()->create();
    $this->actingAs($project->owner);

    $this->patch(route('projects.status.update', $project), ['status' => 'active'])->assertSessionHasNoErrors();
    $this->patch(route('projects.status.update', $project), ['status' => 'completed'])->assertSessionHasNoErrors();

    expect($project->refresh()->status)->toBe(ProjectStatus::Completed)
        ->and($project->completed_at)->not->toBeNull();

    $this->patch(route('projects.status.update', $project), ['status' => 'active'])->assertSessionHasNoErrors();

    expect($project->refresh()->status)->toBe(ProjectStatus::Active)
        ->and($project->completed_at)->toBeNull();
});

test('a project in planning cannot be completed directly', function () {
    $project = Project::factory()->create();

    $this->actingAs($project->owner)
        ->patch(route('projects.status.update', $project), ['status' => 'completed'])
        ->assertSessionHasErrors(['status' => 'A Planning project cannot be moved to Completed.']);

    expect($project->refresh()->status)->toBe(ProjectStatus::Planning);
});

test('the status cannot be changed through the edit form', function () {
    $project = Project::factory()->create();

    $this->actingAs($project->owner)->patch(route('projects.update', $project), [
        'name' => $project->name, 'color' => 'blue', 'owner_id' => $project->owner_id, 'status' => 'completed',
    ])->assertSessionHasErrors('status');
});

test('the overview shows progress from the tasks that are done', function () {
    $project = Project::factory()->active()->create();
    Task::factory()->count(3)->done()->for($project)->create();
    Task::factory()->for($project)->create();

    $this->actingAs($project->owner)->get(route('projects.show', $project))
        ->assertOk()
        ->assertSee('75%')
        ->assertSee('3 of 4 tasks done');
});

test('managers can delete a project with its tasks', function () {
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create();

    $this->actingAs(User::factory()->supervisor()->create())
        ->delete(route('projects.destroy', $project))
        ->assertRedirect(route('projects.index'));

    $this->assertModelMissing($project);
    $this->assertModelMissing($task);
});

test('projects of another organization are not found', function () {
    $foreign = app(Tenancy::class)->runAs(Organization::factory()->create(), fn () => Project::factory()->create());

    $this->actingAs(User::factory()->admin()->create())->get(route('projects.show', $foreign))->assertNotFound();
});

test('project names are escaped', function () {
    $project = Project::factory()->create(['name' => '<script>alert(1)</script>']);

    $this->actingAs($project->owner)->get(route('projects.index'))
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});
