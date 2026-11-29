<?php

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Models\Milestone;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Projects\ProjectSpreadsheet;
use App\Support\Tenancy;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Fill in a downloaded template the way a person would, and return it as an upload.
 *
 * @param  array<string, mixed>  $projectValues
 * @param  list<list<mixed>>  $milestones
 * @param  list<list<mixed>>  $tasks
 */
function filledTemplate(?Project $project, array $projectValues = [], array $milestones = [], array $tasks = []): UploadedFile
{
    $spreadsheet = app(ProjectSpreadsheet::class)->template($project, User::projectEligible()->get());

    foreach (array_keys(ProjectSpreadsheet::ProjectFields) as $index => $key) {
        if (array_key_exists($key, $projectValues)) {
            $spreadsheet->getSheetByName(__('Project'))->setCellValue('B'.($index + 2), $projectValues[$key]);
        }
    }

    $firstFreeRow = ($project?->milestones()->count() ?? 0) + 2;
    $spreadsheet->getSheetByName(__('Milestones'))->fromArray($milestones ?: [[null]], null, "A{$firstFreeRow}", true);
    $spreadsheet->getSheetByName(__('Tasks'))->fromArray($tasks ?: [[null]], null, 'A2', true);

    $path = tempnam(sys_get_temp_dir(), 'plan').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'plan.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

test('the template for a new project has the project, milestone and task sheets with dropdowns', function () {
    $manager = User::factory()->supervisor()->create();

    $response = $this->actingAs($manager)->get(route('projects.import.template'));

    $response->assertOk()->assertDownload('new-project-template.xlsx');
    $path = tempnam(sys_get_temp_dir(), 'template');
    file_put_contents($path, $response->streamedContent());
    $spreadsheet = IOFactory::load($path);

    expect($spreadsheet->getSheetNames())->toBe(['Instructions', 'Project', 'Milestones', 'Lists', 'Tasks'])
        ->and($spreadsheet->getSheetByName('Tasks')->getCell('A1')->getValue())->toBe('Task *')
        ->and($spreadsheet->getSheetByName('Tasks')->getCell('C2')->getDataValidation()->getFormula1())->toContain('Lists!')
        ->and($spreadsheet->getSheetByName('Lists')->getSheetState())->toBe('hidden');
});

test('a project manager can set up a whole project from the template', function () {
    $manager = User::factory()->supervisor()->create();
    $developer = User::factory()->agent()->create(['email' => 'dev@acme.test']);

    $upload = filledTemplate(null,
        ['name' => 'Office move', 'description' => 'Move to the new building', 'start_date' => '2026-12-01', 'due_date' => ExcelDate::PHPToExcel(new DateTime('2027-01-31')), 'color' => 'Teal'],
        [['Preparation', '2026-12-15'], ['Move day', '2027-01-20', 'Everything on site']],
        [
            ['Book movers', 'Preparation', 'In Progress', 'High', 'DEV@acme.test', 3, 4, 2.5, '2026-12-10', 'Get three quotes'],
            ['Label furniture', 'preparation', null, null, null, null, 6],
            ['Set up network', 'Move day', 'Done', 'Critical', $developer->email],
        ],
    );

    $response = $this->actingAs($manager)->post(route('projects.import.store'), ['file' => $upload]);

    $project = Project::sole();
    $response->assertRedirect(route('projects.board', $project))
        ->assertSessionHas('status', 'Project created from the template with 2 milestones and 3 tasks.');
    expect($project)->name->toBe('Office move')
        ->status->toBe(ProjectStatus::Planning)
        ->color->toBe('teal')
        ->owner_id->toBe($manager->id)
        ->and($project->due_date->toDateString())->toBe('2027-01-31')
        ->and($project->members->pluck('id')->sort()->values()->all())->toBe(collect([$manager->id, $developer->id])->sort()->values()->all());

    $movers = Task::where('title', 'Book movers')->sole();
    expect($movers)->status->toBe(TaskStatus::InProgress)
        ->priority->toBe(TicketPriority::High)
        ->assignee_id->toBe($developer->id)
        ->story_points->toBe(3)
        ->planned_hours->toBe(4.0)
        ->remaining_hours->toBe(2.5)
        ->creator_id->toBe($manager->id)
        ->and($movers->milestone->name)->toBe('Preparation')
        ->and($movers->due_date->toDateString())->toBe('2026-12-10');

    $labels = Task::where('title', 'Label furniture')->sole();
    expect($labels)->status->toBe(TaskStatus::Todo)
        ->priority->toBe(TicketPriority::Medium)
        ->remaining_hours->toBe(6.0)
        ->and($labels->milestone->name)->toBe('Preparation')
        ->and(Task::where('title', 'Set up network')->sole()->completed_at)->not->toBeNull();
});

test('statuses and priorities can be written in Khmer', function () {
    $upload = filledTemplate(null, ['name' => 'Khmer plan'], [], [['Translate menu', null, __('In Progress', locale: 'km'), __('High', locale: 'km')]]);

    $this->actingAs(User::factory()->supervisor()->create())->post(route('projects.import.store'), ['file' => $upload])->assertSessionHasNoErrors();

    expect(Task::sole())->status->toBe(TaskStatus::InProgress)->priority->toBe(TicketPriority::High);
});

test('a template filled in Khmer can be uploaded by someone using English', function () {
    app()->setLocale('km');
    $upload = filledTemplate(null, ['name' => 'Khmer template'], [['ដំណាក់កាល ១']], [['Survey users', 'ដំណាក់កាល ១', __('In Review')]]);
    app()->setLocale('en');

    $this->actingAs(User::factory()->supervisor()->create())->post(route('projects.import.store'), ['file' => $upload])->assertSessionHasNoErrors();

    expect(Task::sole())->status->toBe(TaskStatus::InReview)
        ->and(Task::sole()->milestone->name)->toBe('ដំណាក់កាល ១');
});

test('nothing is imported when any row has a problem, and every problem is listed with its row', function () {
    $upload = filledTemplate(null, ['name' => 'Broken plan', 'start_date' => '2026-12-10', 'due_date' => '2026-12-01'], [['Phase 1']], [
        ['Fine task', 'Phase 1'],
        [null, 'Phase 1', 'To Do'],
        ['Bad status', null, 'Doing'],
        ['Bad milestone', 'Phase 9'],
        ['Unknown person', null, null, null, 'nobody@example.test'],
        ['Bad hours', null, null, null, null, null, 'lots'],
    ]);

    $response = $this->actingAs(User::factory()->supervisor()->create())->post(route('projects.import.store'), ['file' => $upload]);

    $response->assertSessionHasErrors('file');
    $problems = session('errors')->get('file');
    expect(Project::count())->toBe(0)
        ->and(Task::count())->toBe(0)
        ->and($problems)->toContain('Project sheet: The "Due date" field must be a date after or equal to "Start date".')
        ->and($problems)->toContain('Tasks sheet, row 3: The "Task" field is required.')
        ->and($problems)->toContain('Tasks sheet, row 4: "Doing" is not a status. Use To Do, In Progress, In Review, Done.')
        ->and($problems)->toContain('Tasks sheet, row 5: The milestone "Phase 9" is not on the Milestones sheet.')
        ->and($problems)->toContain('Tasks sheet, row 6: Nobody in your workspace who can work on projects has the email nobody@example.test.')
        ->and($problems)->toContain('Tasks sheet, row 7: The "Planned hours" field must be a number.');
});

test('people from another company cannot be assigned through an import', function () {
    $outsider = app(Tenancy::class)->runAs(Organization::factory()->create(), fn () => User::factory()->agent()->create(['email' => 'outsider@other.test']));
    $upload = filledTemplate(null, ['name' => 'Plan'], [], [['Task', null, null, null, $outsider->email]]);

    $this->actingAs(User::factory()->supervisor()->create())->post(route('projects.import.store'), ['file' => $upload])
        ->assertSessionHasErrors('file');

    expect(Project::count())->toBe(0);
});

test('members can add tasks to an existing project, reusing its milestones', function () {
    $member = User::factory()->agent()->create();
    $project = Project::factory()->active()->withMembers($member)->create();
    $milestone = Milestone::factory()->for($project)->create(['name' => 'Beta']);
    Task::factory()->for($project)->create(['position' => 4]);

    $upload = filledTemplate($project, tasks: [['Write docs', 'beta', null, null, $member->email, null, 3]]);

    $this->actingAs($member)->get(route('projects.tasks-import.template', $project))->assertOk()->assertDownload();
    $this->actingAs($member)->post(route('projects.tasks-import.store', $project), ['file' => $upload])
        ->assertRedirect(route('projects.board', $project))
        ->assertSessionHas('status', 'Imported no milestones and 1 task.');

    $task = $project->tasks()->where('title', 'Write docs')->sole();
    expect($task->milestone_id)->toBe($milestone->id)
        ->and($task->position)->toBe(5)
        ->and($project->milestones()->count())->toBe(1);
});

test('only people who manage the project can add milestones or new members through an import', function () {
    $member = User::factory()->agent()->create();
    $outsider = User::factory()->agent()->create();
    $project = Project::factory()->active()->withMembers($member)->create();

    $upload = filledTemplate($project, milestones: [['New phase']], tasks: [['Task', null, null, null, $outsider->email]]);

    $this->actingAs($member)->post(route('projects.tasks-import.store', $project), ['file' => $upload])->assertSessionHasErrors('file');

    expect(session('errors')->get('file'))
        ->toContain('Milestones sheet, row 2: Only the project owner or a project manager can add milestones.')
        ->toContain("Tasks sheet, row 2: {$outsider->email} is not a member of this project. Ask the project owner to add them first.")
        ->and($project->tasks()->count())->toBe(0);
});

test('a file that is not an Excel workbook is rejected', function () {
    $this->actingAs(User::factory()->supervisor()->create())
        ->post(route('projects.import.store'), ['file' => UploadedFile::fake()->create('plan.csv', 1, 'text/csv')])
        ->assertSessionHasErrors(['file' => 'Upload an Excel (.xlsx) file made from the template.']);

    $this->actingAs(User::factory()->supervisor()->create())
        ->post(route('projects.import.store'), ['file' => UploadedFile::fake()->createWithContent('plan.xlsx', 'not a spreadsheet')])
        ->assertSessionHasErrors(['file' => 'The file could not be read. Upload an Excel (.xlsx) file made from the template.']);
});

test('people who cannot start projects cannot import new ones', function () {
    $agent = User::factory()->agent()->create();

    $this->actingAs($agent)->get(route('projects.import.create'))->assertForbidden();
    $this->actingAs($agent)->get(route('projects.import.template'))->assertForbidden();
    $this->actingAs($agent)->post(route('projects.import.store'), ['file' => filledTemplate(null, ['name' => 'Plan'])])->assertForbidden();
});

test('people outside a project cannot import into it', function () {
    $project = Project::factory()->active()->create();

    $this->actingAs(User::factory()->agent()->create())->get(route('projects.tasks-import.create', $project))->assertForbidden();
});

test('the import pages render', function () {
    $project = Project::factory()->active()->create();

    $this->actingAs($project->owner)->get(route('projects.import.create'))->assertOk()->assertSee('Download Excel template');
    $this->actingAs($project->owner)->get(route('projects.tasks-import.create', $project))->assertOk()->assertSee('Import tasks');
});
