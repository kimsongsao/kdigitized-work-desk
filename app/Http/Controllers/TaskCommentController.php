<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskCommentRequest;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;

class TaskCommentController extends Controller
{
    /**
     * Add a comment to the task's discussion.
     */
    public function store(StoreTaskCommentRequest $request, Task $task): RedirectResponse
    {
        $comment = $task->comments()->make($request->validated());
        $comment->author()->associate($request->user());
        $comment->save();

        $task->touch();

        return redirect()->route('tasks.show', $task)->withFragment('comments')->with('status', __('Comment added.'));
    }
}
