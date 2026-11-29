<?php

namespace App\Http\Controllers;

use App\Actions\Projects\ImportProjectSpreadsheet;
use App\Http\Requests\ImportProjectRequest;
use App\Models\Project;
use App\Models\User;
use App\Services\Projects\ProjectSpreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectImportController extends Controller
{
    /**
     * Show the page for setting up a new project from an Excel template.
     */
    public function create(): View
    {
        Gate::authorize('create', Project::class);

        return view('projects.import', ['project' => null]);
    }

    /**
     * Download the template for a new project.
     */
    public function template(ProjectSpreadsheet $spreadsheet): StreamedResponse
    {
        Gate::authorize('create', Project::class);

        return $this->download($spreadsheet, null, User::projectEligible()->orderBy('name')->get(), 'new-project-template.xlsx');
    }

    /**
     * Create a project with its milestones and tasks from the uploaded template.
     */
    public function store(ImportProjectRequest $request, ImportProjectSpreadsheet $import): RedirectResponse
    {
        $result = $import->handle($request->user(), $request->file('file')->getRealPath());

        return redirect()->route('projects.board', $result['project'])->with('status', $this->summary($result, created: true));
    }

    /**
     * Show the page for adding milestones and tasks to the project from an Excel template.
     */
    public function createForProject(Project $project): View
    {
        Gate::authorize('work', $project);

        return view('projects.import', ['project' => $project]);
    }

    /**
     * Download the template for adding to the project, listing its milestones and people.
     */
    public function templateForProject(Project $project, ProjectSpreadsheet $spreadsheet): StreamedResponse
    {
        Gate::authorize('work', $project);

        $project->loadMissing(['owner', 'members']);
        $people = collect([$project->owner, ...$project->members])->filter()->unique('id')->sortBy('name')->values();

        return $this->download($spreadsheet, $project, $people, Str::slug($project->name).'-tasks.xlsx');
    }

    /**
     * Add the milestones and tasks in the uploaded template to the project.
     */
    public function storeForProject(ImportProjectRequest $request, Project $project, ImportProjectSpreadsheet $import): RedirectResponse
    {
        $result = $import->handle($request->user(), $request->file('file')->getRealPath(), $project);

        return redirect()->route('projects.board', $project)->with('status', $this->summary($result, created: false));
    }

    /**
     * @param  Collection<int, User>  $people
     */
    private function download(ProjectSpreadsheet $spreadsheet, ?Project $project, Collection $people, string $filename): StreamedResponse
    {
        $workbook = $spreadsheet->template($project, $people);

        return response()->streamDownload(
            fn () => (new Xlsx($workbook))->save('php://output'),
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /**
     * @param  array{project: Project, milestones: int, tasks: int}  $result
     */
    private function summary(array $result, bool $created): string
    {
        $counts = __(':milestones and :tasks', [
            'milestones' => trans_choice('{0} no milestones|{1} 1 milestone|[2,*] :count milestones', $result['milestones'], ['count' => $result['milestones']]),
            'tasks' => trans_choice('{0} no tasks|{1} 1 task|[2,*] :count tasks', $result['tasks'], ['count' => $result['tasks']]),
        ]);

        return $created
            ? __('Project created from the template with :counts.', ['counts' => $counts])
            : __('Imported :counts.', ['counts' => $counts]);
    }
}
