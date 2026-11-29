<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Planned hours are the original estimate; remaining hours are updated as work progresses.
     * Every change to the remaining hours is kept, so an hours burndown can show past days.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->decimal('planned_hours', 6, 2)->nullable()->after('story_points');
            $table->decimal('remaining_hours', 6, 2)->nullable()->after('planned_hours');
        });

        Schema::create('task_hour_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->decimal('remaining_hours', 6, 2);
            $table->timestamp('recorded_at');

            $table->index(['task_id', 'recorded_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('task_hour_snapshots');

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn(['planned_hours', 'remaining_hours']);
        });
    }
};
