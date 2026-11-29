<?php

namespace App\Actions\Projects;

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\Projects\InvalidSpreadsheetException;
use App\Services\Projects\ProjectSpreadsheet;
use BackedEnum;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ImportProjectSpreadsheet
{
    /**
     * The most milestones and tasks one file may add.
     */
    public const int MaxMilestones = 100;

    public const int MaxTasks = 1000;

    /**
     * The most problems listed back to the user; the rest are summarised.
     */
    private const int MaxListedErrors = 25;

    public function __construct(private ProjectSpreadsheet $spreadsheet) {}

    /**
     * Create a project from a filled-in template, or add milestones and tasks to an existing project.
     *
     * Every row is checked first and nothing is saved unless the whole file is valid. Milestones that
     * already exist in the project (matched by name) are reused. Assignees join the project as members,
     * which on an existing project needs permission to manage it.
     *
     * @return array{project: Project, milestones: int, tasks: int}
     *
     * @throws ValidationException
     */
    public function handle(User $actor, string $path, ?Project $project = null): array
    {
        try {
            $data = $this->spreadsheet->read($path);
        } catch (InvalidSpreadsheetException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        $errors = [];
        $canManage = $project === null || $actor->can('update', $project);
        $people = $this->peopleByEmail([
            ...array_column($data['tasks'], 'assignee'),
            $data['project']['owner'] ?? null,
        ]);

        $projectAttributes = $project === null ? $this->projectAttributes($data['project'], $people, $actor, $errors) : null;

        $existingMilestones = $project?->milestones()->get()->keyBy(fn (Milestone $milestone): string => mb_strtolower($milestone->name)) ?? collect();
        $newMilestones = $this->milestoneAttributes($data['milestones'], $existingMilestones, $canManage, $errors);

        $memberIds = $project ? collect([$project->owner_id, ...$project->members()->pluck('users.id')])->filter()->all() : [];
        $tasks = $this->taskAttributes($data['tasks'], $existingMilestones->keys()->merge(array_keys($newMilestones)), $people, $memberIds, $canManage, $errors);

        if ($project !== null && $newMilestones === [] && $tasks === [] && $errors === []) {
            $errors[] = __('The file has no milestones or tasks to import.');
        }

        if (count($newMilestones) > self::MaxMilestones || count($tasks) > self::MaxTasks) {
            $errors[] = __('One file can add at most :milestones milestones and :tasks tasks.', ['milestones' => self::MaxMilestones, 'tasks' => self::MaxTasks]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => $this->summarise($errors)]);
        }

        return DB::transaction(function () use ($actor, $project, $projectAttributes, $existingMilestones, $newMilestones, $tasks): array {
            if ($project === null) {
                $project = Project::create($projectAttributes);
            }

            $project->members()->syncWithoutDetaching(
                collect($tasks)->pluck('assignee_id')->push($project->owner_id)->filter()->unique()->values()->all()
            );

            $milestoneIds = $existingMilestones->map->id;
            foreach ($newMilestones as $key => $attributes) {
                $milestoneIds[$key] = $project->milestones()->create($attributes)->id;
            }

            $positions = $project->tasks()->toBase()->selectRaw('status, max(position) as position')->groupBy('status')->pluck('position', 'status');

            foreach ($tasks as $attributes) {
                $task = new Task([...collect($attributes)->except('milestone')->all(), 'milestone_id' => $attributes['milestone'] ? $milestoneIds[$attributes['milestone']] : null]);
                $task->project()->associate($project);
                $task->creator()->associate($actor);
                $task->position = $positions[$task->status->value] = ($positions[$task->status->value] ?? 0) + 1;
                $task->save();
            }

            return ['project' => $project, 'milestones' => count($newMilestones), 'tasks' => count($tasks)];
        });
    }

    /**
     * Check the Project sheet of a new project.
     *
     * @param  ?array<string, ?string>  $row
     * @param  Collection<string, User>  $people
     * @param  list<string>  $errors
     * @return array<string, mixed>
     */
    private function projectAttributes(?array $row, Collection $people, User $actor, array &$errors): array
    {
        if ($row === null) {
            $errors[] = __('The file has no Project sheet. Download the template for a new project and start from it.');

            return [];
        }

        $row['color'] = $row['color'] !== null ? mb_strtolower($row['color']) : 'blue';

        $validator = Validator::make($row, [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', ...($row['start_date'] !== null ? ['after_or_equal:start_date'] : [])],
            'color' => [Rule::in(Team::Colors)],
        ], attributes: $this->attributeNames(ProjectSpreadsheet::ProjectFields));

        foreach ($validator->errors()->all() as $message) {
            $errors[] = __('Project sheet: :message', ['message' => $message]);
        }

        $owner = $actor;
        if ($row['owner'] !== null) {
            $owner = $people->get(mb_strtolower($row['owner']));

            if ($owner === null) {
                $errors[] = __('Project sheet: :message', ['message' => $this->unknownPersonMessage($row['owner'])]);
            }
        }

        return [
            'name' => $row['name'],
            'description' => $row['description'],
            'start_date' => $row['start_date'],
            'due_date' => $row['due_date'],
            'color' => $row['color'],
            'owner_id' => $owner?->id,
            'status' => ProjectStatus::Planning,
        ];
    }

    /**
     * Check the Milestones sheet. Rows naming an existing milestone are skipped, so it can be reused.
     *
     * @param  list<array<string, ?string>>  $rows
     * @param  Collection<string, Milestone>  $existing
     * @param  list<string>  $errors
     * @return array<string, array<string, ?string>> The new milestones, keyed by lower-case name.
     */
    private function milestoneAttributes(array $rows, Collection $existing, bool $canManage, array &$errors): array
    {
        $milestones = [];

        foreach ($rows as $row) {
            $prefix = __('Milestones sheet, row :row', ['row' => $row['row']]);
            $validator = Validator::make($row, [
                'name' => ['required', 'string', 'max:150'],
                'due_date' => ['nullable', 'date_format:Y-m-d'],
                'description' => ['nullable', 'string', 'max:255'],
            ], attributes: $this->attributeNames(ProjectSpreadsheet::MilestoneColumns));

            if ($validator->fails()) {
                array_push($errors, ...array_map(fn (string $message): string => "{$prefix}: {$message}", $validator->errors()->all()));

                continue;
            }

            $key = mb_strtolower($row['name']);

            if ($existing->has($key)) {
                continue;
            }

            if (isset($milestones[$key])) {
                $errors[] = "{$prefix}: ".__('The milestone ":name" is listed more than once.', ['name' => $row['name']]);
            } elseif (! $canManage) {
                $errors[] = "{$prefix}: ".__('Only the project owner or a project manager can add milestones.');
            }

            $milestones[$key] = ['name' => $row['name'], 'due_date' => $row['due_date'], 'description' => $row['description']];
        }

        return $milestones;
    }

    /**
     * Check the Tasks sheet.
     *
     * @param  list<array<string, ?string>>  $rows
     * @param  Collection<int, string>  $milestoneKeys
     * @param  Collection<string, User>  $people
     * @param  list<int>  $memberIds
     * @param  list<string>  $errors
     * @return list<array<string, mixed>>
     */
    private function taskAttributes(array $rows, Collection $milestoneKeys, Collection $people, array $memberIds, bool $canManage, array &$errors): array
    {
        $tasks = [];

        foreach ($rows as $row) {
            $prefix = __('Tasks sheet, row :row', ['row' => $row['row']]);
            $rowErrors = Validator::make($row, [
                'title' => ['required', 'string', 'max:200'],
                'description' => ['nullable', 'string', 'max:10000'],
                'story_points' => ['nullable', 'integer', 'min:0', 'max:100'],
                'planned_hours' => ['nullable', 'numeric', 'min:0', 'max:9999'],
                'remaining_hours' => ['nullable', 'numeric', 'min:0', 'max:9999'],
                'due_date' => ['nullable', 'date_format:Y-m-d'],
            ], attributes: $this->attributeNames(ProjectSpreadsheet::TaskColumns))->errors()->all();

            $status = $row['status'] === null ? TaskStatus::Todo : $this->enumFromLabel(TaskStatus::class, $row['status']);
            if ($status === null) {
                $rowErrors[] = __('":value" is not a status. Use :options.', ['value' => $row['status'], 'options' => $this->optionList(TaskStatus::class)]);
            }

            $priority = $row['priority'] === null ? TicketPriority::Medium : $this->enumFromLabel(TicketPriority::class, $row['priority']);
            if ($priority === null) {
                $rowErrors[] = __('":value" is not a priority. Use :options.', ['value' => $row['priority'], 'options' => $this->optionList(TicketPriority::class)]);
            }

            $milestone = $row['milestone'] === null ? null : mb_strtolower($row['milestone']);
            if ($milestone !== null && ! $milestoneKeys->contains($milestone)) {
                $rowErrors[] = __('The milestone ":name" is not on the Milestones sheet.', ['name' => $row['milestone']]);
            }

            $assignee = null;
            if ($row['assignee'] !== null) {
                $assignee = $people->get(mb_strtolower($row['assignee']));

                if ($assignee === null) {
                    $rowErrors[] = $this->unknownPersonMessage($row['assignee']);
                } elseif (! $canManage && ! in_array($assignee->id, $memberIds, true)) {
                    $rowErrors[] = __(':email is not a member of this project. Ask the project owner to add them first.', ['email' => $row['assignee']]);
                }
            }

            if ($rowErrors !== []) {
                array_push($errors, ...array_map(fn (string $message): string => "{$prefix}: {$message}", $rowErrors));

                continue;
            }

            $tasks[] = [
                'title' => $row['title'],
                'description' => $row['description'],
                'status' => $status,
                'priority' => $priority,
                'story_points' => $row['story_points'] === null ? null : (int) $row['story_points'],
                'planned_hours' => $row['planned_hours'] === null ? null : round((float) $row['planned_hours'], 2),
                'remaining_hours' => $row['remaining_hours'] === null ? null : round((float) $row['remaining_hours'], 2),
                'due_date' => $row['due_date'],
                'assignee_id' => $assignee?->id,
                'milestone' => $milestone,
            ];
        }

        return $tasks;
    }

    /**
     * Find the people who can work on projects by email, ignoring case.
     *
     * @param  list<?string>  $emails
     * @return Collection<string, User>
     */
    private function peopleByEmail(array $emails): Collection
    {
        $emails = collect($emails)->filter()->map(fn (string $email): string => mb_strtolower($email))->unique()->values();

        if ($emails->isEmpty()) {
            return collect();
        }

        return User::projectEligible()
            ->whereIn(DB::raw('lower(email)'), $emails)
            ->get()
            ->keyBy(fn (User $user): string => mb_strtolower($user->email));
    }

    private function unknownPersonMessage(string $email): string
    {
        return __('Nobody in your workspace who can work on projects has the email :email.', ['email' => $email]);
    }

    /**
     * Match a status or priority by its value or its label in any supported language, ignoring case.
     *
     * @template TEnum of TaskStatus|TicketPriority
     *
     * @param  class-string<TEnum>  $enum
     * @return TEnum|null
     */
    private function enumFromLabel(string $enum, string $text): ?BackedEnum
    {
        $text = mb_strtolower(trim($text));

        foreach ($enum::cases() as $case) {
            $names = collect(array_keys(config('helpdesk.locales')))
                ->map(fn (string $locale): string => mb_strtolower($case->label($locale)))
                ->push($case->value, str_replace('_', ' ', $case->value));

            if ($names->contains($text)) {
                return $case;
            }
        }

        return null;
    }

    /**
     * @param  class-string<TaskStatus|TicketPriority>  $enum
     */
    private function optionList(string $enum): string
    {
        return collect($enum::cases())->map(fn (BackedEnum $case): string => $case->label())->join(', ');
    }

    /**
     * Name validation attributes after the template's translated column headers.
     *
     * @param  array<string, string>  $columns
     * @return array<string, string>
     */
    private function attributeNames(array $columns): array
    {
        return array_map(fn (string $label): string => '"'.__($label).'"', $columns);
    }

    /**
     * Keep the error list readable for files with many problems.
     *
     * @param  list<string>  $errors
     * @return list<string>
     */
    private function summarise(array $errors): array
    {
        if (count($errors) <= self::MaxListedErrors) {
            return $errors;
        }

        $hidden = count($errors) - self::MaxListedErrors;

        return [
            ...array_slice($errors, 0, self::MaxListedErrors),
            trans_choice('{1} …and 1 more problem.|[2,*] …and :count more problems.', $hidden, ['count' => $hidden]),
        ];
    }
}
