<?php

namespace App\Http\Resources;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Project
 */
class ProjectResource extends JsonResource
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
            'status' => $this->status->value,
            'color' => $this->color,
            'owner' => UserResource::make($this->whenLoaded('owner')),
            'team' => $this->whenLoaded('team', fn () => $this->team ? ['id' => $this->team->id, 'name' => $this->team->name] : null),
            'members' => UserResource::collection($this->whenLoaded('members')),
            'start_date' => $this->start_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'completed_at' => $this->completed_at,
            'is_overdue' => $this->isOverdue(),
            'progress' => $this->whenCounted('tasks', fn () => $this->progress()),
            'task_counts' => $this->whenCounted('tasks', fn () => [
                'total' => $this->tasks_count,
                'done' => $this->done_tasks_count,
                'overdue' => $this->overdue_tasks_count,
            ]),
            'milestones' => MilestoneResource::collection($this->whenLoaded('milestones')),
            'abilities' => [
                'work' => $request->user()?->can('work', $this->resource) ?? false,
                'update' => $request->user()?->can('update', $this->resource) ?? false,
            ],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
