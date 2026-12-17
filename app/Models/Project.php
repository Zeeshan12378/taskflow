<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Project extends Model
{
    use HasFactory;

    public const DEFAULT_WORKFLOW_STATUSES = [
        ['name' => 'To Do', 'category' => 'todo', 'position' => 0, 'is_complete' => false, 'color' => 'slate'],
        ['name' => 'In Progress', 'category' => 'in_progress', 'position' => 1, 'is_complete' => false, 'color' => 'blue'],
        ['name' => 'Complete', 'category' => 'done', 'position' => 2, 'is_complete' => true, 'color' => 'emerald'],
        ['name' => 'Verify', 'category' => 'review', 'position' => 3, 'is_complete' => false, 'color' => 'amber'],
        ['name' => 'Closed', 'category' => 'done', 'position' => 4, 'is_complete' => true, 'color' => 'gray'],
        ['name' => 'Blocked', 'category' => 'blocked', 'position' => 5, 'is_complete' => false, 'color' => 'red'],
    ];

    protected $fillable = [
        'user_id',
        'name',
        'key',
        'description',
        'status',
        'team_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (Project $project): void {
            if (blank($project->key)) {
                $project->key = self::suggestKey((string) $project->name);
            }
        });
    }

    /**
     * A short uppercase key for task numbers: initials for several words
     * ("Website refresh" → WR), the first letters for one word ("Launch" → LAUN).
     */
    public static function suggestKey(string $name): string
    {
        $words = preg_split('/[^\pL\pN]+/u', Str::ascii($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $key = count($words) > 1
            ? implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), array_slice($words, 0, 4)))
            : mb_substr($words[0] ?? '', 0, 4);

        $key = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $key) ?? '');

        if ($key === '' || ! ctype_alpha($key[0])) {
            $key = 'P'.$key;
        }

        return substr(str_pad($key, 2, 'X'), 0, 10);
    }

    /**
     * Hands out the next task number. The row lock keeps two tasks created at
     * the same moment from getting the same number.
     */
    public function claimTaskNumber(): int
    {
        return DB::transaction(function (): int {
            $next = (int) self::query()->whereKey($this->getKey())->lockForUpdate()->value('next_task_number');
            self::query()->whereKey($this->getKey())->update(['next_task_number' => $next + 1]);

            return max($next, 1);
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ProjectStatus, $this> */
    public function statuses(): HasMany
    {
        return $this->hasMany(ProjectStatus::class)->orderBy('position');
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<Cycle, $this> */
    public function cycles(): HasMany
    {
        return $this->hasMany(Cycle::class)->orderByDesc('start_date');
    }

    /** @return HasMany<TaskTemplate, $this> */
    public function taskTemplates(): HasMany
    {
        return $this->hasMany(TaskTemplate::class)->orderBy('name');
    }

    /** @return HasMany<ProjectLabel, $this> */
    public function labels(): HasMany
    {
        return $this->hasMany(ProjectLabel::class)->orderBy('name');
    }

    /** @return HasMany<RecurringTaskSchedule, $this> */
    public function recurringTaskSchedules(): HasMany
    {
        return $this->hasMany(RecurringTaskSchedule::class)->orderBy('next_run_on');
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function scopeAccessibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $query) use ($user): void {
            $query->where('user_id', $user->id)
                ->orWhereHas('team.members', fn (Builder $members) => $members->whereKey($user->id))
                ->orWhereHas('members', fn (Builder $members) => $members->whereKey($user->id));
        });
    }

    /**
     * Projects in the person's open workspace: a team's projects, or everything they can see.
     */
    public function scopeInCurrentWorkspace(Builder $query, User $user): Builder
    {
        $workspace = $user->currentWorkspace();

        return $this->scopeAccessibleTo($query, $user)
            ->when($workspace !== null, fn (Builder $query) => $query->where('team_id', $workspace?->id));
    }

    /**
     * The highest role the person holds here: project owner, team role, or direct project role.
     */
    public function roleFor(User $user): ?Role
    {
        if ($this->user_id === $user->id) {
            return Role::Owner;
        }

        $this->loadMissing(['team.members', 'members']);

        $roles = array_filter([
            $this->team?->roleFor($user),
            ($member = $this->members->firstWhere('id', $user->id)) ? Role::fromPivot($member->getRelation('pivot')->getAttribute('role')) : null,
        ]);

        return collect($roles)->sortByDesc(fn (Role $role): int => $role->rank())->first();
    }

    public function isAccessibleBy(User $user): bool
    {
        return $this->roleFor($user) !== null;
    }

    public function canManage(User $user): bool
    {
        return $this->roleFor($user)?->canManage() ?? false;
    }

    public function canEditTasks(User $user): bool
    {
        return $this->roleFor($user)?->canEditTasks() ?? false;
    }

    public function accessibleMembers()
    {
        $this->loadMissing(['user', 'team.members', 'members']);

        $users = collect([$this->user]);

        if ($this->team) {
            $users = $users->concat($this->team->members);
        }

        return $users->concat($this->members)->unique('id')->sortBy('name')->values();
    }

    public function accessibleMemberIds(): array
    {
        return $this->accessibleMembers()->pluck('id')->all();
    }

    /**
     * People who can be assigned or asked to review: everyone with access except viewers.
     */
    public function assignableMembers(): Collection
    {
        return $this->accessibleMembers()
            ->filter(fn (User $member): bool => $this->canEditTasks($member))
            ->values();
    }

    /**
     * @return array<int, int>
     */
    public function assignableMemberIds(): array
    {
        return $this->assignableMembers()->pluck('id')->all();
    }
}
