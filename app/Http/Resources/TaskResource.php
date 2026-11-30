<?php

namespace App\Http\Resources;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Task
 */
class TaskResource extends JsonResource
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
            'project' => $this->whenLoaded('project', fn () => [
                'id' => $this->project->id,
                'name' => $this->project->name,
                'color' => $this->project->color,
                'status' => $this->project->status->value,
            ]),
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'priority' => $this->priority->value,
            'story_points' => $this->story_points,
            'planned_hours' => $this->planned_hours,
            'remaining_hours' => $this->remaining_hours,
            'due_date' => $this->due_date?->toDateString(),
            'is_overdue' => $this->isOverdue(),
            'assignee' => UserResource::make($this->whenLoaded('assignee')),
            'creator' => UserResource::make($this->whenLoaded('creator')),
            'milestone' => $this->whenLoaded('milestone', fn () => $this->milestone ? ['id' => $this->milestone->id, 'name' => $this->milestone->name] : null),
            'ticket' => $this->whenLoaded('ticket', fn () => $this->ticket && $request->user()?->can('view', $this->ticket)
                ? ['id' => $this->ticket->id, 'reference' => $this->ticket->reference, 'subject' => $this->ticket->subject]
                : null),
            'comments_count' => $this->whenCounted('comments'),
            'comments' => TaskCommentResource::collection($this->whenLoaded('comments')),
            'started_at' => $this->started_at,
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
