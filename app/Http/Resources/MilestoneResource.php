<?php

namespace App\Http\Resources;

use App\Models\Milestone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Milestone
 */
class MilestoneResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'due_date' => $this->due_date?->toDateString(),
            'completed_at' => $this->completed_at,
            'is_overdue' => $this->isOverdue(),
            'progress' => $this->whenCounted('tasks', fn () => $this->progress()),
            'task_counts' => $this->whenCounted('tasks', fn () => [
                'total' => $this->tasks_count,
                'done' => $this->done_tasks_count,
            ]),
        ];
    }
}
