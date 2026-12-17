<?php

namespace App\Enums;

/**
 * What a workflow column means, independent of what the team names it.
 */
enum StatusCategory: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Review = 'review';
    case Blocked = 'blocked';
    case Done = 'done';

    /**
     * Names that historically carried review or blocked behaviour.
     */
    private const REVIEW_NAMES = ['verify', 'in review', 'qa', 'quality assurance'];

    public function label(): string
    {
        return match ($this) {
            self::Todo => 'To do',
            self::InProgress => 'In progress',
            self::Review => 'Review (needs a reviewer)',
            self::Blocked => 'Blocked (needs a reason)',
            self::Done => 'Done',
        };
    }

    /**
     * Best guess for a column created without an explicit category.
     */
    public static function guessFromName(string $name, bool $isComplete = false): self
    {
        $normalizedName = strtolower(trim($name));

        return match (true) {
            $normalizedName === 'blocked' => self::Blocked,
            in_array($normalizedName, self::REVIEW_NAMES, true) => self::Review,
            $isComplete => self::Done,
            in_array($normalizedName, ['to do', 'todo', 'backlog'], true) => self::Todo,
            default => self::InProgress,
        };
    }
}
