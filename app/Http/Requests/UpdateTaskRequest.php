<?php

namespace App\Http\Requests;

use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Models\Project;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class UpdateTaskRequest extends StoreTaskRequest
{
    /**
     * Get the validation rules that apply to the request. Every field is optional so quick actions can change one at a time.
     *
     * @return array<string, ValidationRule|Closure|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'status' => ['sometimes', 'required', Rule::enum(TaskStatus::class)],
            'priority' => ['sometimes', 'required', Rule::enum(TicketPriority::class)],
            ...$this->sharedRules(),
        ];
    }

    /**
     * Get the project the task belongs to.
     */
    public function project(): Project
    {
        return $this->route('task')->project;
    }
}
