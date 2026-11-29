<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\TaskHourSnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The remaining hours of a task at a moment in time, recorded whenever they change.
 */
#[Fillable(['remaining_hours', 'recorded_at'])]
class TaskHourSnapshot extends Model
{
    /** @use HasFactory<TaskHourSnapshotFactory> */
    use BelongsToOrganization, HasFactory;

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'remaining_hours' => 'float',
            'recorded_at' => 'datetime',
        ];
    }

    /**
     * Get the task the snapshot belongs to.
     *
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
