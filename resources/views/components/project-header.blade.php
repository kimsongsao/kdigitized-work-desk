@props(['project', 'active' => 'overview'])

@php
    use App\Enums\ProjectStatus;

    $user = auth()->user();
    $canUpdate = $user->can('update', $project);
    $openTaskCount = $project->tasks()->open()->count();
    $lifecycle = collect([
        ProjectStatus::Active->value => match ($project->status) {
            ProjectStatus::Planning => [__('Start project'), 'ti-player-play', 'btn-primary', null],
            ProjectStatus::OnHold => [__('Resume project'), 'ti-player-play', 'btn-primary', null],
            ProjectStatus::Completed => [__('Reopen project'), 'ti-refresh', 'btn-outline-secondary', null],
            default => null,
        },
        ProjectStatus::Completed->value => $project->status === ProjectStatus::Active
            ? [__('Complete project'), 'ti-flag-check', 'btn-success', $openTaskCount > 0 ? trans_choice('{1} 1 task is still open. Complete the project anyway?|[2,*] :count tasks are still open. Complete the project anyway?', $openTaskCount, ['count' => $openTaskCount]) : null]
            : null,
        ProjectStatus::Planning->value => $project->status === ProjectStatus::Cancelled ? [__('Reopen project'), 'ti-refresh', 'btn-outline-secondary', null] : null,
    ])->filter();
    $secondary = collect([
        ProjectStatus::OnHold->value => in_array($project->status, [ProjectStatus::Planning, ProjectStatus::Active], true) ? [__('Put on hold'), 'ti-player-pause', '', __('Put this project on hold?')] : null,
        ProjectStatus::Cancelled->value => $project->status->isOpen() ? [__('Cancel project'), 'ti-circle-x', 'text-danger', __('Cancel this project? Its tasks become read-only.')] : null,
    ])->filter();
    $tabs = [
        'overview' => [__('Overview'), 'ti-layout-dashboard', route('projects.show', $project)],
        'board' => [__('Board'), 'ti-layout-kanban', route('projects.board', $project)],
        'tasks' => [__('Tasks'), 'ti-list-check', route('projects.tasks.index', $project)],
        'milestones' => [__('Milestones'), 'ti-flag', route('projects.milestones.index', $project)],
        'reports' => [__('Reports'), 'ti-chart-line', route('projects.reports', $project)],
    ];
@endphp

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-3 align-items-center">
            <div class="col-auto">
                <span class="avatar avatar-md bg-{{ $project->color }} text-white"><i class="ti ti-briefcase fs-2"></i></span>
            </div>
            <div class="col">
                <div class="page-pretitle"><a href="{{ route('projects.index') }}" class="text-reset">{{ __('Projects') }}</a></div>
                <h2 class="page-title">{{ $project->name }}</h2>
                <div class="d-flex flex-wrap gap-2 mt-1">
                    <x-badge :value="$project->status" />
                    @if ($project->isOverdue())
                        <span class="badge bg-red-lt"><i class="ti ti-alarm"></i> {{ __('Overdue') }}</span>
                    @endif
                    @if ($project->due_date)
                        <span class="text-secondary small"><i class="ti ti-calendar-due"></i> {{ __('Due :date', ['date' => $project->due_date->translatedFormat('j M Y')]) }}</span>
                    @endif
                </div>
            </div>
            <div class="col-12 col-md-auto ms-auto d-print-none">
                <div class="btn-list">
                    @can('work', $project)
                        <a href="{{ route('projects.tasks.create', $project) }}" class="btn btn-outline-primary"><i class="ti ti-plus icon"></i> {{ __('New task') }}</a>
                    @endcan
                    @if ($canUpdate)
                        @foreach ($lifecycle as $status => [$label, $icon, $style, $confirm])
                            <form method="POST" action="{{ route('projects.status.update', $project) }}" @if ($confirm) data-confirm="{{ $confirm }}" @endif>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ $status }}">
                                <button type="submit" class="btn {{ $style }}"><i class="ti {{ $icon }} icon"></i> {{ $label }}</button>
                            </form>
                        @endforeach
                    @endif
                    @if ($canUpdate || $user->can('work', $project))
                        <div class="dropdown">
                            <button type="button" class="btn btn-icon" data-bs-toggle="dropdown" aria-label="{{ __('More actions') }}"><i class="ti ti-dots-vertical"></i></button>
                            <div class="dropdown-menu dropdown-menu-end">
                                @can('work', $project)
                                    <a href="{{ route('projects.tasks-import.create', $project) }}" class="dropdown-item"><i class="ti ti-file-spreadsheet icon dropdown-item-icon"></i> {{ __('Import tasks from Excel') }}</a>
                                @endcan
                                @if ($canUpdate)
                                <a href="{{ route('projects.edit', $project) }}" class="dropdown-item"><i class="ti ti-pencil icon dropdown-item-icon"></i> {{ __('Edit project') }}</a>
                                @foreach ($secondary as $status => [$label, $icon, $style, $confirm])
                                    <form method="POST" action="{{ route('projects.status.update', $project) }}" data-confirm="{{ $confirm }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $status }}">
                                        <button type="submit" class="dropdown-item {{ $style }}"><i class="ti {{ $icon }} icon dropdown-item-icon"></i> {{ $label }}</button>
                                    </form>
                                @endforeach
                                @can('delete', $project)
                                    <div class="dropdown-divider"></div>
                                    <form method="POST" action="{{ route('projects.destroy', $project) }}" data-confirm="{{ __('Delete this project with all of its milestones and tasks? This cannot be undone.') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="dropdown-item text-danger"><i class="ti ti-trash icon dropdown-item-icon"></i> {{ __('Delete project') }}</button>
                                    </form>
                                @endcan
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <ul class="nav nav-bordered project-tabs mt-3">
            @foreach ($tabs as $key => [$label, $icon, $url])
                <li class="nav-item">
                    <a href="{{ $url }}" @class(['nav-link', 'active' => $active === $key]) @if ($active === $key) aria-current="page" @endif>
                        <i class="ti {{ $icon }} icon me-1"></i> {{ $label }}
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</div>

@unless ($project->status->isOpen())
    <div class="container-xl mt-3">
        <div @class(['alert mb-0', 'alert-success' => $project->status === ProjectStatus::Completed, 'alert-secondary' => $project->status === ProjectStatus::Cancelled])>
            <div class="d-flex gap-2">
                <i class="ti {{ $project->status->icon() }} icon alert-icon"></i>
                <div>
                    @if ($project->status === ProjectStatus::Completed)
                        {{ __('This project was completed on :date. Tasks are read-only until it is reopened.', ['date' => $project->completed_at?->forViewer()->translatedFormat('j M Y')]) }}
                    @else
                        {{ __('This project was cancelled. Tasks are read-only until it is reopened.') }}
                    @endif
                </div>
            </div>
        </div>
    </div>
@endunless
