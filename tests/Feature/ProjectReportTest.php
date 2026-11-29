<?php

use App\Enums\TaskStatus;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Reports\ProjectReport;
use Carbon\CarbonImmutable;

/**
 * Create a task at the given moment, optionally finishing it later.
 *
 * @param  array<string, mixed>  $attributes
 */
function taskCreatedAt(Project $project, string $createdAt, array $attributes = [], ?string $doneAt = null): Task
{
    test()->travelTo(CarbonImmutable::parse($createdAt));
    $task = Task::factory()->for($project)->create($attributes);

    if ($doneAt !== null) {
        test()->travelTo(CarbonImmutable::parse($doneAt));
        $task->update(['status' => TaskStatus::Done]);
    }

    return $task;
}

test('the burndown tracks remaining work, scope changes and the ideal line up to the due date', function () {
    $project = Project::factory()->active()->create(['start_date' => '2026-10-01', 'due_date' => '2026-10-11']);
    taskCreatedAt($project, '2026-10-01 09:00', ['story_points' => 3], doneAt: '2026-10-03 10:00');
    taskCreatedAt($project, '2026-10-01 09:00', ['story_points' => 5]);
    taskCreatedAt($project, '2026-10-04 09:00', ['story_points' => 2]);
    $this->travelTo(CarbonImmutable::parse('2026-10-06 12:00'));

    $burndown = (new ProjectReport($project))->burndown();

    expect($burndown['labels'])->toHaveCount(11)
        ->and($burndown['labels'][0])->toBe('2026-10-01')
        ->and($burndown['due'])->toBe('2026-10-11')
        ->and($burndown['has_points'])->toBeTrue()
        ->and($burndown['tasks']['remaining'])->toBe([2, 2, 1, 2, 2, 2, null, null, null, null, null])
        ->and($burndown['tasks']['scope'])->toBe([2, 2, 2, 3, 3, 3, null, null, null, null, null])
        ->and($burndown['points']['remaining'])->toBe([8, 8, 5, 7, 7, 7, null, null, null, null, null])
        ->and($burndown['tasks']['ideal'][0])->toBe(3.0)
        ->and($burndown['tasks']['ideal'][5])->toBe(1.5)
        ->and($burndown['tasks']['ideal'][10])->toBe(0.0);
});

test('the hours burndown follows the recorded remaining hours of each task', function () {
    $project = Project::factory()->active()->create(['start_date' => '2026-10-01', 'due_date' => '2026-10-05']);
    $task = taskCreatedAt($project, '2026-10-01 09:00', ['planned_hours' => 10]);
    taskCreatedAt($project, '2026-10-02 09:00', ['planned_hours' => 4], doneAt: '2026-10-03 09:00');
    $this->travelTo(CarbonImmutable::parse('2026-10-02 15:00'));
    $task->update(['remaining_hours' => 6]);
    $this->travelTo(CarbonImmutable::parse('2026-10-03 15:00'));
    $task->update(['remaining_hours' => 5.5]);
    $this->travelTo(CarbonImmutable::parse('2026-10-04 12:00'));

    $burndown = (new ProjectReport($project))->burndown();

    expect($burndown['has_hours'])->toBeTrue()
        ->and($burndown['hours']['remaining'])->toBe([10.0, 10.0, 5.5, 5.5, null])
        ->and($burndown['hours']['scope'])->toBe([10.0, 14.0, 14.0, 14.0, null])
        ->and($burndown['hours']['ideal'][0])->toBe(14.0);
});

test('the burndown counts days in the viewer time zone', function () {
    $project = Project::factory()->active()->create(['start_date' => '2026-10-01', 'due_date' => '2026-10-05']);
    taskCreatedAt($project, '2026-10-01 02:00', doneAt: '2026-10-02 20:00');
    $this->travelTo(CarbonImmutable::parse('2026-10-04 12:00'));

    expect((new ProjectReport($project, timezone: 'UTC'))->burndown()['tasks']['remaining'])->toBe([1, 0, 0, 0, null])
        ->and((new ProjectReport($project, timezone: 'Asia/Phnom_Penh'))->burndown()['tasks']['remaining'])->toBe([1, 1, 0, 0, null]);
});

test('the burndown runs past the due date while work is still open, and has no ideal line without a due date', function () {
    $project = Project::factory()->active()->create(['start_date' => '2026-10-01', 'due_date' => null]);
    taskCreatedAt($project, '2026-10-01 09:00');
    $this->travelTo(CarbonImmutable::parse('2026-10-03 12:00'));

    $burndown = (new ProjectReport($project))->burndown();

    expect($burndown['labels'])->toBe(['2026-10-01', '2026-10-02', '2026-10-03'])
        ->and($burndown['tasks']['ideal'])->toBeNull()
        ->and($burndown['has_points'])->toBeFalse();

    $project->update(['due_date' => '2026-10-02']);

    expect((new ProjectReport($project->fresh()))->burndown()['labels'])->toHaveCount(3);
});

test('a milestone burndown only covers its own tasks and due date', function () {
    $project = Project::factory()->active()->create(['start_date' => '2026-09-01', 'due_date' => '2026-12-31']);
    $milestone = Milestone::factory()->for($project)->create(['due_date' => '2026-10-10']);
    taskCreatedAt($project, '2026-09-01 09:00');
    taskCreatedAt($project, '2026-10-05 09:00', ['milestone_id' => $milestone->id]);
    $this->travelTo(CarbonImmutable::parse('2026-10-06 12:00'));

    $burndown = (new ProjectReport($project, $milestone))->burndown();

    expect($burndown['labels'][0])->toBe('2026-10-05')
        ->and(end($burndown['labels']))->toBe('2026-10-10')
        ->and($burndown['tasks']['scope'][0])->toBe(1);
});

test('a project without tasks has no burndown', function () {
    expect((new ProjectReport(Project::factory()->create()))->burndown())->toBeNull();
});

test('velocity, forecast and cycle time come from finished tasks', function () {
    $project = Project::factory()->active()->create(['start_date' => '2026-09-01', 'due_date' => '2026-11-30']);

    foreach (['2026-09-29', '2026-10-06', '2026-10-14', '2026-10-21'] as $day) {
        taskCreatedAt($project, "{$day} 09:00", ['story_points' => 2], doneAt: "{$day} 15:00");
    }
    $timed = taskCreatedAt($project, '2026-10-24 09:00');
    $this->travelTo(CarbonImmutable::parse('2026-10-25 09:00'));
    $timed->update(['status' => TaskStatus::InProgress]);
    $this->travelTo(CarbonImmutable::parse('2026-10-27 09:00'));
    $timed->update(['status' => TaskStatus::Done]);
    taskCreatedAt($project, '2026-10-27 10:00');
    taskCreatedAt($project, '2026-10-27 10:00');
    $this->travelTo(CarbonImmutable::parse('2026-10-28 12:00'));

    $report = new ProjectReport($project);
    $velocity = $report->velocity();
    $forecast = $report->forecast();
    $cycleTime = $report->cycleTime();

    expect($velocity['labels'])->toHaveCount(8)
        ->and(end($velocity['labels']))->toBe('2026-10-26')
        ->and(array_slice($velocity['tasks'], -5))->toBe([1, 1, 1, 1, 1])
        ->and(array_slice($velocity['points'], -5))->toBe([2, 2, 2, 2, 0])
        ->and($forecast['remaining'])->toBe(2)
        ->and($forecast['per_week'])->toBe(1.0)
        ->and($forecast['date']->toDateString())->toBe('2026-11-11')
        ->and($forecast['on_track'])->toBeTrue()
        ->and($cycleTime['done'])->toBe(5)
        ->and($cycleTime['cycle_days'])->toBe(2.0);
});

test('the forecast is empty until tasks are being finished', function () {
    $project = Project::factory()->active()->create();
    Task::factory()->for($project)->create();

    expect((new ProjectReport($project))->forecast())->toMatchArray(['remaining' => 1, 'per_week' => 0.0, 'date' => null, 'on_track' => null]);
});

test('the workload lists open work per member and unassigned work last', function () {
    $member = User::factory()->agent()->create();
    $project = Project::factory()->active()->withMembers($member)->create();
    Task::factory()->for($project)->assigned($member)->create(['status' => TaskStatus::InProgress, 'story_points' => 3]);
    Task::factory()->for($project)->assigned($member)->overdue()->create();
    Task::factory()->for($project)->assigned($member)->done()->create();
    Task::factory()->for($project)->create();

    $workload = (new ProjectReport($project))->workload();
    $memberRow = $workload->first(fn (array $row) => $row['user']?->is($member));

    expect($memberRow)->toMatchArray(['todo' => 1, 'in_progress' => 1, 'in_review' => 0, 'open_points' => 3, 'overdue' => 1, 'done_recently' => 1])
        ->and($workload->last()['user'])->toBeNull()
        ->and($workload->last()['todo'])->toBe(1);
});

test('project members can open the reports, optionally for one milestone', function () {
    $member = User::factory()->agent()->create();
    $project = Project::factory()->active()->withMembers($member)->create();
    $milestone = Milestone::factory()->for($project)->create(['name' => 'Beta launch']);
    Task::factory()->for($project)->create(['milestone_id' => $milestone->id, 'story_points' => 5]);

    $this->actingAs($member)->get(route('projects.reports', $project))
        ->assertOk()
        ->assertSee('Burndown')
        ->assertSee('Story points');

    $this->actingAs($member)->get(route('projects.reports', [$project, 'milestone' => $milestone->id]))
        ->assertOk()
        ->assertSee('Beta launch');
});

test('people outside the project cannot open its reports', function () {
    $project = Project::factory()->active()->create();

    $this->actingAs(User::factory()->agent()->create())->get(route('projects.reports', $project))->assertForbidden();
});

test('the reports reject a milestone of another project', function () {
    $project = Project::factory()->active()->create();

    $this->actingAs($project->owner)->get(route('projects.reports', [$project, 'milestone' => Milestone::factory()->create()->id]))
        ->assertNotFound();
});
