<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Rules\AssignableUser;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;

class BulkUpdateTicketsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request: staff who can triage or assign tickets.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user->hasPermission(Permission::TicketsManage) || $user->hasPermission(Permission::TicketsAssign);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The change is one "field:value" pair, such as "status:resolved", "priority:high", "assignee:me" or "assignee:none",
     * so every option in the bulk menu can be a plain submit button.
     *
     * @return array<string, ValidationRule|Closure|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tickets' => ['required', 'array', 'max:100'],
            'tickets.*' => ['integer', 'distinct'],
            'change' => ['required', 'string', 'regex:/^(status|priority|assignee):[a-z0-9_]+$/', $this->allowedChange()],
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
            'tickets.required' => __('Select at least one ticket.'),
        ];
    }

    /**
     * Get the ticket attribute and its new value, e.g. ['assignee_id', 12] or ['status', 'resolved'].
     *
     * @return array{0: 'status'|'priority'|'assignee_id', 1: string|int|null}
     */
    public function change(): array
    {
        [$field, $value] = explode(':', $this->validated('change'), 2);

        return match ($field) {
            'assignee' => ['assignee_id', match ($value) {
                'me' => $this->user()->id,
                'none' => null,
                default => (int) $value,
            }],
            default => [$field, $value],
        };
    }

    /**
     * Ensure the user may make this kind of change and the new value is valid.
     */
    private function allowedChange(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            [$field, $newValue] = explode(':', (string) $value, 2) + [1 => ''];
            $user = $this->user();

            $permission = $field === 'assignee' ? Permission::TicketsAssign : Permission::TicketsManage;
            if (! $user->hasPermission($permission)) {
                $fail(__('You are not allowed to make this change.'));

                return;
            }

            $valid = match ($field) {
                'status' => TicketStatus::tryFrom($newValue) !== null,
                'priority' => TicketPriority::tryFrom($newValue) !== null,
                'assignee' => $newValue === 'none' || Validator::make(
                    ['assignee' => $newValue === 'me' ? $user->id : $newValue],
                    ['assignee' => [new AssignableUser]],
                )->passes(),
                default => false,
            };

            if (! $valid) {
                $fail(__('The selected change is invalid.'));
            }
        };
    }
}
