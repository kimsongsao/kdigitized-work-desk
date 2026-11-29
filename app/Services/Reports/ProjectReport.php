<?php

namespace App\Services\Reports;

use App\Enums\TaskStatus;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskHourSnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Delivery metrics for one project, or for one of its milestones: burndown, velocity, cycle time and workload.
 *
 * Days are counted on the viewer's local calendar. A project holds at most a few hundred tasks,
 * so they are loaded once and aggregated in memory.
 */
class ProjectReport
{
    /**
     * Burndown charts longer than this many days are drawn with one point per week.
     */
    private const int DailyPointsLimit = 120;

    /**
     * The number of full weeks the forecast averages the throughput over.
     */
    private const int ForecastWeeks = 4;

    /** @var Collection<int, Task>|null */
    private ?Collection $tasks = null;

    public function __construct(
        public readonly Project $project,
        public readonly ?Milestone $milestone = null,
        public readonly string $timezone = 'UTC',
    ) {}

    /**
     * Get the remaining work on each day from the start of the scope to its due date (or today, if later).
     *
     * Days after today are null so the actual line stops at today while the ideal line runs on to the due date.
     *
     * Hours come from the recorded history of each task's remaining hours; scope is the planned hours.
     *
     * @return array{labels: list<string>, today: string, due: ?string, has_points: bool, has_hours: bool, tasks: array{remaining: list<?int>, scope: list<?int>, ideal: ?list<float>}, points: array{remaining: list<?int>, scope: list<?int>, ideal: ?list<float>}, hours: array{remaining: list<?float>, scope: list<?float>, ideal: ?list<float>}}|null
     */
    public function burndown(): ?array
    {
        $tasks = $this->tasks();

        if ($tasks->isEmpty()) {
            return null;
        }

        $today = $this->today();
        $due = $this->dueDate();
        $start = $this->startDate();
        $end = $due ?? $today;

        if ($tasks->contains(fn (Task $task): bool => $task->completed_at === null)) {
            $end = $end->max($today);
        } else {
            $end = $end->max($this->localDate($tasks->max('completed_at')));
        }

        $start = $start->min($end);
        $days = $this->days($start, $end);
        $totalTasks = $tasks->count();
        $totalPoints = (int) $tasks->sum('story_points');
        $totalHours = (float) $tasks->sum('planned_hours');
        $snapshots = $this->hourSnapshots();

        $series = ['tasks' => ['remaining' => [], 'scope' => []], 'points' => ['remaining' => [], 'scope' => []], 'hours' => ['remaining' => [], 'scope' => []]];
        $dated = $tasks->map(fn (Task $task): array => [
            'created' => $this->localDate($task->created_at)->toDateString(),
            'completed' => $task->completed_at ? $this->localDate($task->completed_at)->toDateString() : null,
            'points' => (int) $task->story_points,
            'planned' => (float) $task->planned_hours,
            'current' => (float) ($task->remaining_hours ?? $task->planned_hours),
            'snapshots' => $snapshots->get($task->id, []),
        ]);

        foreach ($days as $day) {
            if ($day->greaterThan($today)) {
                foreach (['tasks', 'points', 'hours'] as $unit) {
                    $series[$unit]['remaining'][] = null;
                    $series[$unit]['scope'][] = null;
                }

                continue;
            }

            $date = $day->toDateString();
            $inScope = $dated->filter(fn (array $task): bool => $task['created'] <= $date);
            $remaining = $inScope->filter(fn (array $task): bool => $task['completed'] === null || $task['completed'] > $date);

            $series['tasks']['scope'][] = $inScope->count();
            $series['tasks']['remaining'][] = $remaining->count();
            $series['points']['scope'][] = $inScope->sum('points');
            $series['points']['remaining'][] = $remaining->sum('points');
            $series['hours']['scope'][] = round($inScope->sum('planned'), 2);
            $series['hours']['remaining'][] = round($remaining->sum(fn (array $task): float => $this->remainingHoursOn($task, $date)), 2);
        }

        $series['tasks']['ideal'] = $due ? $this->idealLine($days, $start, $due, $totalTasks) : null;
        $series['points']['ideal'] = $due ? $this->idealLine($days, $start, $due, $totalPoints) : null;
        $series['hours']['ideal'] = $due ? $this->idealLine($days, $start, $due, $totalHours) : null;

        return [
            'labels' => $days->map(fn (CarbonImmutable $day): string => $day->toDateString())->all(),
            'today' => $today->toDateString(),
            'due' => $due?->toDateString(),
            'has_points' => $totalPoints > 0,
            'has_hours' => $totalHours > 0,
            ...$series,
        ];
    }

    /**
     * Get the tasks and story points finished in each of the last weeks, oldest first. Weeks start on Monday.
     *
     * Hours are the planned hours of the tasks finished that week.
     *
     * @return array{labels: list<string>, tasks: list<int>, points: list<int>, hours: list<float>}
     */
    public function velocity(int $weeks = 8): array
    {
        $thisWeek = $this->today()->startOfWeek(CarbonInterface::MONDAY);
        $done = $this->doneTasks();
        $result = ['labels' => [], 'tasks' => [], 'points' => [], 'hours' => []];

        for ($offset = $weeks - 1; $offset >= 0; $offset--) {
            $weekStart = $thisWeek->subWeeks($offset);
            $inWeek = $done->filter(fn (Task $task): bool => $this->localDate($task->completed_at)->between($weekStart, $weekStart->addDays(6)));

            $result['labels'][] = $weekStart->toDateString();
            $result['tasks'][] = $inWeek->count();
            $result['points'][] = (int) $inWeek->sum('story_points');
            $result['hours'][] = round((float) $inWeek->sum('planned_hours'), 2);
        }

        return $result;
    }

    /**
     * Estimate when the open tasks will be done at the pace of the last few full weeks.
     *
     * @return array{remaining: int, per_week: float, date: ?CarbonImmutable, on_track: ?bool}
     */
    public function forecast(): array
    {
        $remaining = $this->tasks()->whereNull('completed_at')->count();
        $thisWeek = $this->today()->startOfWeek(CarbonInterface::MONDAY);
        $finished = $this->doneTasks()->filter(fn (Task $task): bool => $this->localDate($task->completed_at)->between($thisWeek->subWeeks(self::ForecastWeeks), $thisWeek->subDay()));
        $perWeek = round($finished->count() / self::ForecastWeeks, 1);

        $date = match (true) {
            $remaining === 0 => null,
            $perWeek > 0 => $this->today()->addDays((int) ceil($remaining / $perWeek * 7)),
            default => null,
        };
        $due = $this->dueDate();

        return [
            'remaining' => $remaining,
            'per_week' => $perWeek,
            'date' => $date,
            'on_track' => $date && $due ? $date->lessThanOrEqualTo($due) : null,
        ];
    }

    /**
     * Get the average number of days from creating a task to finishing it (lead time),
     * and from starting work on it to finishing it (cycle time).
     *
     * @return array{done: int, lead_days: ?float, cycle_days: ?float}
     */
    public function cycleTime(): array
    {
        $done = $this->doneTasks();
        $started = $done->whereNotNull('started_at');

        return [
            'done' => $done->count(),
            'lead_days' => $done->isEmpty() ? null : round($done->avg(fn (Task $task): float => $task->created_at->diffInSeconds($task->completed_at) / 86400), 1),
            'cycle_days' => $started->isEmpty() ? null : round($started->avg(fn (Task $task): float => $task->started_at->diffInSeconds($task->completed_at) / 86400), 1),
        ];
    }

    /**
     * Get each person's open work, overdue tasks and recently finished tasks. Unassigned work is the last row.
     *
     * @return Collection<int, array{user: ?User, todo: int, in_progress: int, in_review: int, open_points: int, open_hours: float, overdue: int, done_recently: int}>
     */
    public function workload(int $recentDays = 30): Collection
    {
        $this->project->loadMissing(['owner', 'members']);
        $since = $this->today()->subDays($recentDays - 1);
        $byAssignee = $this->tasks()->groupBy(fn (Task $task): int => $task->assignee_id ?? 0);

        $row = function (?User $user, Collection $tasks) use ($since): array {
            $open = $tasks->whereNull('completed_at');

            return [
                'user' => $user,
                'todo' => $open->where('status', TaskStatus::Todo)->count(),
                'in_progress' => $open->where('status', TaskStatus::InProgress)->count(),
                'in_review' => $open->where('status', TaskStatus::InReview)->count(),
                'open_points' => (int) $open->sum('story_points'),
                'open_hours' => round((float) $open->sum('remaining_hours'), 2),
                'overdue' => $open->filter(fn (Task $task): bool => $task->isOverdue())->count(),
                'done_recently' => $tasks->whereNotNull('completed_at')->filter(fn (Task $task): bool => $this->localDate($task->completed_at)->greaterThanOrEqualTo($since))->count(),
            ];
        };

        $people = collect([$this->project->owner, ...$this->project->members])->filter()->unique('id')->sortBy('name');
        $rows = $people->map(fn (User $user): array => $row($user, $byAssignee->get($user->id, collect())))->values();

        if ($byAssignee->has(0)) {
            $rows->push($row(null, $byAssignee->get(0)));
        }

        return $rows;
    }

    /**
     * Get the tasks in the report's scope.
     *
     * @return Collection<int, Task>
     */
    public function tasks(): Collection
    {
        return $this->tasks ??= $this->project->tasks()
            ->when($this->milestone, fn ($query, Milestone $milestone) => $query->whereBelongsTo($milestone))
            ->get(['id', 'project_id', 'assignee_id', 'status', 'story_points', 'planned_hours', 'remaining_hours', 'due_date', 'created_at', 'started_at', 'completed_at']);
    }

    /**
     * Get each task's remaining-hours history as [local date, hours] pairs, oldest first.
     *
     * @return Collection<int, list<array{0: string, 1: float}>>
     */
    private function hourSnapshots(): Collection
    {
        return TaskHourSnapshot::query()
            ->whereIn('task_id', $this->tasks()->modelKeys())
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get(['task_id', 'remaining_hours', 'recorded_at'])
            ->groupBy('task_id')
            ->map(fn (Collection $snapshots): array => $snapshots
                ->map(fn (TaskHourSnapshot $snapshot): array => [$this->localDate($snapshot->recorded_at)->toDateString(), $snapshot->remaining_hours])
                ->all());
    }

    /**
     * Get a task's remaining hours at the end of the given local day: its last recorded value that day or before.
     * Tasks without any history use their current value; hours estimated only later count as zero before that.
     *
     * @param  array{snapshots: list<array{0: string, 1: float}>, current: float}  $task
     */
    private function remainingHoursOn(array $task, string $date): float
    {
        if ($task['snapshots'] === []) {
            return $task['current'];
        }

        $hours = 0.0;

        foreach ($task['snapshots'] as [$day, $value]) {
            if ($day > $date) {
                break;
            }

            $hours = $value;
        }

        return $hours;
    }

    /**
     * @return Collection<int, Task>
     */
    private function doneTasks(): Collection
    {
        return $this->tasks()->whereNotNull('completed_at');
    }

    /**
     * The first day of the burndown: the project's start date or its first task, whichever is earlier.
     * A milestone has no start date of its own, so it starts with its first task.
     */
    private function startDate(): CarbonImmutable
    {
        $firstTask = $this->localDate($this->tasks()->min('created_at'));

        if ($this->milestone === null && $this->project->start_date !== null) {
            return $firstTask->min(CarbonImmutable::parse($this->project->start_date->toDateString(), $this->timezone));
        }

        return $firstTask;
    }

    private function dueDate(): ?CarbonImmutable
    {
        $due = $this->milestone ? $this->milestone->due_date : $this->project->due_date;

        return $due ? CarbonImmutable::parse($due->toDateString(), $this->timezone) : null;
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone)->startOfDay();
    }

    /**
     * Convert a stored UTC timestamp to the start of its local calendar day.
     */
    private function localDate(CarbonInterface|string $timestamp): CarbonImmutable
    {
        $timestamp = $timestamp instanceof CarbonInterface ? $timestamp->toImmutable() : CarbonImmutable::parse($timestamp, 'UTC');

        return $timestamp->setTimezone($this->timezone)->startOfDay();
    }

    /**
     * Get the days the chart has a point for, always including the first and last day.
     *
     * @return Collection<int, CarbonImmutable>
     */
    private function days(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $step = $this->daysBetween($start, $end) > self::DailyPointsLimit ? 7 : 1;
        $days = collect();

        for ($day = $start; $day->lessThan($end); $day = $day->addDays($step)) {
            $days->push($day);
        }

        return $days->push($end);
    }

    /**
     * Get the straight line from the full scope on the first day down to zero on the due date.
     *
     * @param  Collection<int, CarbonImmutable>  $days
     * @return list<float>
     */
    private function idealLine(Collection $days, CarbonImmutable $start, CarbonImmutable $due, int $total): array
    {
        $length = max(1, $this->daysBetween($start, $due));

        return $days->map(fn (CarbonImmutable $day): float => round(max(0, $total * (1 - $this->daysBetween($start, $day) / $length)), 2))->all();
    }

    /**
     * Count the calendar days between two local dates, ignoring daylight saving shifts.
     */
    private function daysBetween(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) round($from->diffInDays($to));
    }
}
