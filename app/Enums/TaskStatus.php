<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case InReview = 'in_review';
    case Done = 'done';

    /**
     * Get the translated label for the status.
     */
    public function label(?string $locale = null): string
    {
        return __(match ($this) {
            self::Todo => 'To Do',
            self::InProgress => 'In Progress',
            self::InReview => 'In Review',
            self::Done => 'Done',
        }, locale: $locale);
    }

    /**
     * Get the Tabler color used to render the status.
     */
    public function color(): string
    {
        return match ($this) {
            self::Todo => 'secondary',
            self::InProgress => 'blue',
            self::InReview => 'orange',
            self::Done => 'green',
        };
    }

    /**
     * Get the Tabler icon used to render the status.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Todo => 'ti-circle-dashed',
            self::InProgress => 'ti-progress',
            self::InReview => 'ti-eye-check',
            self::Done => 'ti-circle-check',
        };
    }
}
