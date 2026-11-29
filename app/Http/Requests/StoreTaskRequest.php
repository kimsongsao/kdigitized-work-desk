<?php

namespace App\Http\Requests;

use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Models\Project;
use App\Models\Ticket;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreTaskRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('work', $this->project());
    }

    /**
     * Accept the related ticket as a reference like "HD-00042" or a plain number.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('ticket')) {
            $reference = trim((string) $this->input('ticket'));

            $this->merge([
                'ticket_id' => $reference === '' ? null : (preg_match('/^(?:HD-)?0*(\d+)$/i', $reference, $matches) ? (int) $matches[1] : $reference),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|Closure|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['sometimes', 'required', Rule::enum(TaskStatus::class)],
            'priority' => ['sometimes', 'required', Rule::enum(TicketPriority::class)],
            ...$this->sharedRules(),
        ];
    }

    /**
     * Get the rules for the fields that point at the project's people, milestones and tickets.
     *
     * @return array<string, array<mixed>>
     */
    protected function sharedRules(): array
    {
        $project = $this->project();

        return [
            'assignee_id' => ['sometimes', 'nullable', 'integer', Rule::in([$project->owner_id, ...$project->members()->pluck('users.id')])],
            'milestone_id' => ['sometimes', 'nullable', 'integer', Rule::exists('milestones', 'id')->where('project_id', $project->id)],
            'ticket_id' => ['sometimes', 'nullable', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                $ticket = Ticket::find($value);

                if ($ticket === null || $this->user()->cannot('view', $ticket)) {
                    $fail(__('No ticket with that number was found.'));
                }
            }],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'story_points' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'planned_hours' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999'],
            'remaining_hours' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999'],
        ];
    }

    /**
     * Get the custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assignee_id.in' => __('Tasks can only be assigned to the project owner and members.'),
            'ticket_id.integer' => __('No ticket with that number was found.'),
        ];
    }

    /**
     * Get the project the task belongs to.
     */
    public function project(): Project
    {
        return $this->route('project');
    }
}
