<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskCommentRequest;
use App\Http\Resources\TaskCommentResource;
use App\Models\Task;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TaskCommentController extends Controller
{
    /**
     * List the discussion on a task, oldest first.
     */
    public function index(Task $task): AnonymousResourceCollection
    {
        Gate::authorize('view', $task->project);

        return TaskCommentResource::collection($task->comments()->with('author.role')->oldest()->oldest('id')->get());
    }

    /**
     * Add a comment to a task.
     */
    public function store(StoreTaskCommentRequest $request, Task $task): TaskCommentResource
    {
        $comment = $task->comments()->make($request->validated());
        $comment->author()->associate($request->user());
        $comment->save();
        $task->touch();

        return TaskCommentResource::make($comment->load('author.role'));
    }
}
