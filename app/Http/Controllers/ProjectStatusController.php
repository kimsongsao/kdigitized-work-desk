<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Http\Requests\UpdateProjectStatusRequest;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;

class ProjectStatusController extends Controller
{
    /**
     * Move the project to the next stage of its lifecycle.
     */
    public function update(UpdateProjectStatusRequest $request, Project $project): RedirectResponse
    {
        $project->update(['status' => $request->enum('status', ProjectStatus::class)]);

        return back()->with('status', match ($project->status) {
            ProjectStatus::Active => __('Project started.'),
            ProjectStatus::OnHold => __('Project put on hold.'),
            ProjectStatus::Completed => __('Project completed. Well done!'),
            ProjectStatus::Cancelled => __('Project cancelled.'),
            ProjectStatus::Planning => __('Project reopened for planning.'),
        });
    }
}
