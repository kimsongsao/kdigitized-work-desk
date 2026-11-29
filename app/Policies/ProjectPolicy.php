<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class ProjectPolicy
{
    /**
     * Determine whether the user can open the project list.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ProjectsView) || $user->hasPermission(Permission::ProjectsManage);
    }

    /**
     * Determine whether the user can view the project, its board and its tasks.
     */
    public function view(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsManage)
            || ($user->hasPermission(Permission::ProjectsView) && $project->hasMember($user));
    }

    /**
     * Determine whether the user can start new projects.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ProjectsManage);
    }

    /**
     * Determine whether the user can change the project's details, status, members and milestones.
     */
    public function update(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsManage)
            || ($user->hasPermission(Permission::ProjectsView) && $project->owner_id === $user->id);
    }

    /**
     * Determine whether the user can delete the project with all of its tasks.
     */
    public function delete(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsManage);
    }

    /**
     * Determine whether the user can add, change and discuss tasks. Closed projects are read-only.
     */
    public function work(User $user, Project $project): bool
    {
        return $project->status->isOpen() && $this->view($user, $project);
    }

    /**
     * Determine whether the user can delete the task: project managers and the task's creator.
     */
    public function deleteTask(User $user, Project $project, Task $task): bool
    {
        return $this->work($user, $project)
            && ($this->update($user, $project) || $task->creator_id === $user->id);
    }
}
