<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case Planning = 'planning';
    case Active = 'active';
    case OnHold = 'on_hold';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * Get the translated label for the status.
     */
    public function label(?string $locale = null): string
    {
        return __(match ($this) {
            self::Planning => 'Planning',
            self::Active => 'Active',
            self::OnHold => 'On Hold',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        }, locale: $locale);
    }

    /**
     * Get the Tabler color used to render the status.
     */
    public function color(): string
    {
        return match ($this) {
            self::Planning => 'azure',
            self::Active => 'blue',
            self::OnHold => 'purple',
            self::Completed => 'green',
            self::Cancelled => 'secondary',
        };
    }

    /**
     * Get the Tabler icon used to render the status.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Planning => 'ti-pencil',
            self::Active => 'ti-player-play',
            self::OnHold => 'ti-player-pause',
            self::Completed => 'ti-circle-check',
            self::Cancelled => 'ti-circle-x',
        };
    }

    /**
     * Determine if the project is still being planned or worked on.
     */
    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /**
     * Get the statuses of projects that are still being planned or worked on.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Planning, self::Active, self::OnHold];
    }

    /**
     * Get the statuses a project may move to from this status.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Planning => [self::Active, self::OnHold, self::Cancelled],
            self::Active => [self::OnHold, self::Completed, self::Cancelled],
            self::OnHold => [self::Active, self::Cancelled],
            self::Completed => [self::Active],
            self::Cancelled => [self::Planning],
        };
    }

    /**
     * Determine if the project may move from this status to the given status.
     */
    public function canTransitionTo(self $status): bool
    {
        return $status === $this || in_array($status, $this->allowedTransitions(), true);
    }
}
