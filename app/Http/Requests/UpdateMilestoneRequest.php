<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;

class UpdateMilestoneRequest extends StoreMilestoneRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('update', $this->route('milestone')->project);
    }

    /**
     * Get the validation rules that apply to the request. Sending only "completed" marks the milestone reached or not.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required_without:completed', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'due_date' => ['nullable', 'date'],
            'completed' => ['sometimes', 'boolean'],
        ];
    }
}
