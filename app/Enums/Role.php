<?php

namespace App\Enums;

/**
 * What a person may do in a team or project. A person can hold a role through
 * the team and another directly on the project; the higher one applies.
 */
enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';
    case Viewer = 'viewer';

    /**
     * Unknown stored values fall back to Member, which is the column default.
     */
    public static function fromPivot(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Member;
    }

    /**
     * Roles that can be given when adding or changing a member (owner is never handed out).
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return [self::Admin, self::Member, self::Viewer];
    }

    /**
     * @return list<string>
     */
    public static function assignableValues(): array
    {
        return array_map(fn (self $role): string => $role->value, self::assignable());
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Full control, including deleting the team or project.',
            self::Admin => 'Manages settings, members, workflow and sprints.',
            self::Member => 'Creates, edits and moves tasks, and comments.',
            self::Viewer => 'Sees everything and can comment, but cannot change tasks.',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Owner => 4,
            self::Admin => 3,
            self::Member => 2,
            self::Viewer => 1,
        };
    }

    public function canManage(): bool
    {
        return $this->rank() >= self::Admin->rank();
    }

    public function canEditTasks(): bool
    {
        return $this->rank() >= self::Member->rank();
    }

    public function isHigherThan(self $other): bool
    {
        return $this->rank() > $other->rank();
    }
}
