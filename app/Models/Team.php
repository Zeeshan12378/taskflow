<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    use HasFactory;

    protected $fillable = ['owner_id', 'name', 'description'];

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** @return HasMany<Kudo, $this> */
    public function kudos(): HasMany
    {
        return $this->hasMany(Kudo::class);
    }

    /** @return HasMany<TeamCheckIn, $this> */
    public function checkIns(): HasMany
    {
        return $this->hasMany(TeamCheckIn::class);
    }

    /** @return HasMany<Cycle, $this> */
    public function cycles(): HasMany
    {
        return $this->hasMany(Cycle::class)->orderByDesc('start_date');
    }

    /**
     * The person's role in this team, or null when they are not in it.
     */
    public function roleFor(User $user): ?Role
    {
        if ($this->owner_id === $user->id) {
            return Role::Owner;
        }

        $member = $this->relationLoaded('members')
            ? $this->members->firstWhere('id', $user->id)
            : $this->members()->whereKey($user->id)->first();

        return $member === null ? null : Role::fromPivot($member->getRelation('pivot')->getAttribute('role'));
    }

    public function hasMember(User $user): bool
    {
        return $this->roleFor($user) !== null;
    }

    public function isManager(User $user): bool
    {
        return $this->roleFor($user)?->canManage() ?? false;
    }
}
