@php
    use Illuminate\Support\Carbon;

    $scopeName = $milestone?->name ?? __('Whole project');
    $openTasks = $forecast['remaining'];
    $openPoints = $workload->sum('open_points');
    $openHours = round($workload->sum('open_hours'), 2);
    $formatDay = fn (string $day): string => Carbon::parse($day)->translatedFormat('j M');
@endphp

<x-layouts.app :title="__('Reports').' · '.$project->name">
    <x-slot:header>
        <x-project-header :project="$project" active="reports" />
    </x-slot:header>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        @if ($milestones->isNotEmpty())
            <form method="GET" action="{{ route('projects.reports', $project) }}" data-auto-submit>
                <select name="milestone" class="form-select w-auto" aria-label="{{ __('Milestone') }}">
                    <option value="">{{ __('Whole project') }}</option>
                    @foreach ($milestones as $option)
                        <option value="{{ $option->id }}" @selected($milestone?->is($option))>{{ $option->name }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="btn">{{ __('Show') }}</button></noscript>
            </form>
        @endif
        @if ($burndown && ($burndown['has_points'] || $burndown['has_hours']))
            <div class="btn-group ms-md-auto" role="group" aria-label="{{ __('Measure work in') }}" data-unit-toggle>
                <input type="radio" class="btn-check" name="unit" id="unit-tasks" value="tasks" autocomplete="off" checked>
                <label for="unit-tasks" class="btn"><i class="ti ti-list-check icon"></i> {{ __('Tasks') }}</label>
                @if ($burndown['has_hours'])
                    <input type="radio" class="btn-check" name="unit" id="unit-hours" value="hours" autocomplete="off">
                    <label for="unit-hours" class="btn"><i class="ti ti-hourglass icon"></i> {{ __('Hours') }}</label>
                @endif
                @if ($burndown['has_points'])
                    <input type="radio" class="btn-check" name="unit" id="unit-points" value="points" autocomplete="off">
                    <label for="unit-points" class="btn"><i class="ti ti-chart-dots-3 icon"></i> {{ __('Story points') }}</label>
                @endif
            </div>
        @endif
    </div>

    <div class="row row-deck row-cards">
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="subheader">{{ __('Remaining work') }}</div>
                    <div class="h1 mb-1">{{ $openTasks }}</div>
                    <div class="text-secondary small">
                        {{ trans_choice('{0} No open tasks|{1} 1 open task|[2,*] :count open tasks', $openTasks, ['count' => $openTasks]) }}
                        @if ($openPoints > 0) · {{ trans_choice('{1} 1 point|[0,*] :count points', $openPoints, ['count' => $openPoints]) }} @endif
                        @if ($openHours > 0) · {{ __(':hours h', ['hours' => $openHours]) }} @endif
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="subheader">{{ __('Forecast finish') }}</div>
                    @if ($openTasks === 0 && $cycleTime['done'] > 0)
                        <div class="h1 mb-1 text-green"><i class="ti ti-circle-check"></i></div>
                        <div class="text-secondary small">{{ __('Every task is done') }}</div>
                    @elseif ($forecast['date'])
                        <div class="h1 mb-1">{{ $forecast['date']->translatedFormat('j M Y') }}</div>
                        @if ($forecast['on_track'] === true)
                            <span class="badge bg-green-lt"><i class="ti ti-trending-up"></i> {{ __('On track') }}</span>
                        @elseif ($forecast['on_track'] === false)
                            <span class="badge bg-red-lt"><i class="ti ti-alert-triangle"></i> {{ __('Later than the due date') }}</span>
                        @else
                            <div class="text-secondary small">{{ __('At the pace of the last 4 weeks') }}</div>
                        @endif
                    @else
                        <div class="h1 mb-1 text-secondary">—</div>
                        <div class="text-secondary small">{{ __('Finish a few tasks to get a forecast') }}</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="subheader">{{ __('Throughput') }}</div>
                    <div class="h1 mb-1">{{ $forecast['per_week'] }}</div>
                    <div class="text-secondary small">{{ __('Tasks finished per week, last 4 weeks') }}</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="subheader">{{ __('Cycle time') }}</div>
                    <div class="h1 mb-1">{{ $cycleTime['cycle_days'] !== null ? trans_choice('{1} 1 day|[0,*] :count days', $cycleTime['cycle_days'], ['count' => $cycleTime['cycle_days']]) : '—' }}</div>
                    <div class="text-secondary small">
                        {{ __('From starting work to done') }}
                        @if ($cycleTime['lead_days'] !== null)
                            · {{ __('Lead time :days d', ['days' => $cycleTime['lead_days']]) }}
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">{{ __('Burndown') }}</h3>
                        <div class="card-subtitle">
                            {{ $scopeName }}
                            @if ($burndown && $burndown['due'])
                                · {{ __('Due :date', ['date' => Carbon::parse($burndown['due'])->translatedFormat('j M Y')]) }}
                            @endif
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    @if ($burndown)
                        <div id="chart-burndown" role="img" aria-label="{{ __('Burndown chart of the remaining work over time') }}"></div>
                        @unless ($burndown['due'])
                            <div class="text-secondary small mt-2"><i class="ti ti-info-circle"></i> {{ $milestone ? __('Set a due date on the milestone to see the ideal line.') : __('Set a due date on the project to see the ideal line.') }}</div>
                        @endunless
                    @else
                        <x-empty-state icon="ti-chart-line" :title="__('Nothing to chart yet')" :subtitle="__('Add tasks to see how the remaining work burns down over time.')" class="py-4" />
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">{{ __('Velocity') }}</h3>
                        <div class="card-subtitle">{{ __('Work finished each week') }}</div>
                    </div>
                </div>
                <div class="card-body"><div id="chart-velocity" role="img" aria-label="{{ __('Bar chart of the work finished each week') }}"></div></div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">{{ __('Workload') }}</h3>
                        <div class="card-subtitle">{{ __('Open work per person, and tasks done in the last 30 days') }}</div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                            <tr>
                                <th>{{ __('Person') }}</th>
                                <th class="text-end">{{ __('To Do') }}</th>
                                <th class="text-end">{{ __('In Progress') }}</th>
                                <th class="text-end">{{ __('In Review') }}</th>
                                <th class="text-end">{{ __('Hours') }}</th>
                                <th class="text-end">{{ __('Points') }}</th>
                                <th class="text-end">{{ __('Overdue') }}</th>
                                <th class="text-end">{{ __('Done') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($workload as $row)
                                @php
                                    $assigneeFilter = $row['user'] ? $row['user']->id : 'unassigned';
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('projects.board', [$project, 'assignee' => $assigneeFilter, 'milestone' => $milestone?->id]) }}" class="d-flex align-items-center gap-2 text-reset">
                                            @if ($row['user'])
                                                <x-avatar :user="$row['user']" size="xs" /> {{ $row['user']->name }}
                                            @else
                                                <span class="avatar avatar-xs"><i class="ti ti-user-question"></i></span> <span class="fst-italic text-secondary">{{ __('Unassigned') }}</span>
                                            @endif
                                        </a>
                                    </td>
                                    <td class="text-end">{{ $row['todo'] }}</td>
                                    <td class="text-end">{{ $row['in_progress'] }}</td>
                                    <td class="text-end">{{ $row['in_review'] }}</td>
                                    <td class="text-end text-secondary">{{ $row['open_hours'] ? __(':hours h', ['hours' => $row['open_hours'] + 0]) : '—' }}</td>
                                    <td class="text-end text-secondary">{{ $row['open_points'] ?: '—' }}</td>
                                    <td class="text-end">@if ($row['overdue'] > 0)<span class="text-red">{{ $row['overdue'] }}</span>@else 0 @endif</td>
                                    <td class="text-end">{{ $row['done_recently'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @php
        $chartData = [
            'burndown' => $burndown ? [...$burndown, 'labels' => array_map($formatDay, $burndown['labels']), 'today' => $formatDay($burndown['today'])] : null,
            'velocity' => [...$velocity, 'labels' => array_map($formatDay, $velocity['labels'])],
            'labels' => [
                'remaining' => __('Remaining'),
                'ideal' => __('Ideal'),
                'scope' => __('Total scope'),
                'today' => __('Today'),
                'tasks' => __('Tasks'),
                'points' => __('Story points'),
                'hours' => __('Hours'),
                'weekOf' => __('Week of'),
            ],
        ];
    @endphp
    <script type="application/json" id="project-report-data">@json($chartData)</script>

    @push('scripts')
        @vite('resources/js/project-reports.js')
    @endpush
</x-layouts.app>
