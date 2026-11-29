<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\Reports\ProjectReport;
use App\Support\DisplayTimezone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProjectReportController extends Controller
{
    /**
     * Show the project's delivery report: burndown, velocity, cycle time and workload.
     * The report can be narrowed to one milestone.
     */
    public function show(Request $request, Project $project, DisplayTimezone $timezone): View
    {
        Gate::authorize('view', $project);

        $milestones = $project->milestones()->get();
        $milestone = $request->filled('milestone') ? $milestones->find($request->integer('milestone')) ?? abort(404) : null;

        $report = new ProjectReport($project, $milestone, $timezone->get());

        return view('projects.reports', [
            'project' => $project,
            'milestones' => $milestones,
            'milestone' => $milestone,
            'burndown' => $report->burndown(),
            'velocity' => $report->velocity(),
            'forecast' => $report->forecast(),
            'cycleTime' => $report->cycleTime(),
            'workload' => $report->workload(),
        ]);
    }
}
