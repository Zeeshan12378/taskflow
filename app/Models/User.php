<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $focus_started_at
 * @property Carbon|null $focus_until
 * @property Carbon|null $away_until
 */
#[Fillable(['name', 'email', 'password', 'theme'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The workspace team looked up once per request; false until resolved.
     */
    private Team|false|null $resolvedWorkspace = false;

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return BelongsToMany<Team, $this> */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    /** @return BelongsTo<Team, $this> */
    public function currentTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'current_team_id');
    }

    /**
     * The team whose workspace is open, or null for all workspaces. A team the
     * person has since left counts as null.
     */
    public function currentWorkspace(): ?Team
    {
        if ($this->resolvedWorkspace === false) {
            $this->resolvedWorkspace = $this->current_team_id === null
                ? null
                : $this->teams()->whereKey($this->current_team_id)->first();
        }

        return $this->resolvedWorkspace;
    }

    /**
     * Opens a team's workspace, or all workspaces when null. Returns false for a team the person is not in.
     */
    public function switchWorkspace(?int $teamId): bool
    {
        if ($teamId !== null && ! $this->teams()->whereKey($teamId)->exists()) {
            return false;
        }

        $this->forceFill(['current_team_id' => $teamId])->save();
        $this->resolvedWorkspace = false;

        return true;
    }

    /** @return HasMany<Task, $this> */
    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assignee_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'focus_started_at' => 'datetime',
            'focus_until' => 'datetime',
            'away_until' => 'date',
        ];
    }

    public function isFocusing(): bool
    {
        return $this->focus_until !== null && $this->focus_until->isFuture();
    }

    /**
     * Holds new notifications for the given number of minutes.
     */
    public function startFocus(int $minutes): void
    {
        $this->forceFill([
            'focus_started_at' => $this->isFocusing() ? $this->focus_started_at : now(),
            'focus_until' => now()->addMinutes($minutes),
        ])->save();
    }

    /** @return BelongsTo<User, $this> */
    public function awayBackup(): BelongsTo
    {
        return $this->belongsTo(User::class, 'away_backup_id');
    }

    /**
     * Away through the end of the away_until day.
     */
    public function isAway(): bool
    {
        return $this->away_until !== null && $this->away_until->copy()->endOfDay()->isFuture();
    }

    public function endFocus(): void
    {
        $this->forceFill(['focus_started_at' => null, 'focus_until' => null])->save();
    }

    /**
     * Unread notifications the person should see now: while focusing, the
     * ones that arrived during focus wait until it ends.
     *
     * @return MorphMany<DatabaseNotification, $this>
     */
    public function visibleUnreadNotifications(): MorphMany
    {
        $notifications = $this->unreadNotifications();

        if ($this->isFocusing()) {
            $notifications->where('created_at', '<', $this->focus_started_at);
        }

        return $notifications;
    }
}
