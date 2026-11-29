@php
    $templateUrl = $project ? route('projects.tasks-import.template', $project) : route('projects.import.template');
    $uploadUrl = $project ? route('projects.tasks-import.store', $project) : route('projects.import.store');
    $problems = $errors->get('file');
@endphp

<x-layouts.app :title="$project ? __('Import tasks').' · '.$project->name : __('Import a project from Excel')">
    <x-slot:header>
        @if ($project)
            <x-project-header :project="$project" active="" />
        @else
            <x-page-header :pretitle="__('Projects')" :title="__('Import a project from Excel')">
                <div class="text-secondary mt-1">{{ __('Plan the project, its milestones and its tasks in a spreadsheet, then upload it to set everything up at once.') }}</div>
            </x-page-header>
        @endif
    </x-slot:header>

    <div class="row row-cards justify-content-center">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">{{ $project ? __('Add milestones and tasks from Excel') : __('Set up a new project from Excel') }}</h3>
                        <div class="card-subtitle">{{ __('Three steps, and nothing is saved until the whole file checks out.') }}</div>
                    </div>
                </div>
                <div class="card-body">
                    <ol class="import-steps list-unstyled mb-0">
                        <li class="d-flex gap-3 mb-4">
                            <span class="avatar avatar-sm bg-primary-lt flex-shrink-0">1</span>
                            <div class="flex-fill">
                                <div class="fw-medium">{{ __('Download the template') }}</div>
                                <div class="text-secondary small mb-2">
                                    {{ $project
                                        ? __('It lists this project\'s milestones and people, with dropdowns for status, priority and assignee.')
                                        : __('It has sheets for the project, its milestones and its tasks, with dropdowns for status, priority and assignee.') }}
                                </div>
                                <a href="{{ $templateUrl }}" class="btn btn-outline-primary"><i class="ti ti-file-spreadsheet icon"></i> {{ __('Download Excel template') }}</a>
                            </div>
                        </li>
                        <li class="d-flex gap-3 mb-4">
                            <span class="avatar avatar-sm bg-primary-lt flex-shrink-0">2</span>
                            <div>
                                <div class="fw-medium">{{ __('Fill it in') }}</div>
                                <div class="text-secondary small">{{ __('One task per row. Only the task title is required; planned hours, story points, due dates and descriptions are optional.') }}</div>
                            </div>
                        </li>
                        <li class="d-flex gap-3">
                            <span class="avatar avatar-sm bg-primary-lt flex-shrink-0">3</span>
                            <div class="flex-fill">
                                <div class="fw-medium">{{ __('Upload it') }}</div>
                                <form method="POST" action="{{ $uploadUrl }}" enctype="multipart/form-data" class="mt-2">
                                    @csrf
                                    <div class="input-group">
                                        <input type="file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required @class(['form-control', 'is-invalid' => $problems]) aria-label="{{ __('Excel file') }}">
                                        <button type="submit" class="btn btn-primary"><i class="ti ti-upload icon"></i> {{ $project ? __('Import tasks') : __('Create project') }}</button>
                                    </div>
                                    <div class="form-hint">{{ __('Excel (.xlsx), up to 5 MB.') }}</div>
                                </form>
                            </div>
                        </li>
                    </ol>
                </div>

                @if ($problems)
                    <div class="card-body border-top">
                        <div class="alert alert-danger mb-0" role="alert">
                            <div class="d-flex gap-2">
                                <i class="ti ti-alert-triangle icon alert-icon"></i>
                                <div>
                                    <h4 class="alert-title">{{ __('Nothing was imported. Fix these rows and upload the file again:') }}</h4>
                                    <ul class="mb-0 ps-3">
                                        @foreach ($problems as $problem)
                                            <li>{{ $problem }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-layouts.app>
