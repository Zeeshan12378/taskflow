<?php

namespace App\Models;

use App\Enums\StatusCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property StatusCategory $category
 */
class ProjectStatus extends Model
{
    protected static function booted(): void
    {
        static::creating(function (ProjectStatus $status): void {
            if ($status->getAttributes()['category'] ?? null) {
                return;
            }

            $status->category = StatusCategory::guessFromName((string) $status->name, (bool) $status->is_complete);
        });
    }

    protected $fillable = [
        'project_id',
        'name',
        'category',
        'position',
        'is_complete',
        'color',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_complete' => 'boolean',
            'category' => StatusCategory::class,
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'project_status_id');
    }

    public function requiresReviewer(): bool
    {
        return $this->category === StatusCategory::Review;
    }

    public function isBlocked(): bool
    {
        return $this->category === StatusCategory::Blocked;
    }

    /**
     * @param  Builder<ProjectStatus>  $query
     * @return Builder<ProjectStatus>
     */
    public function scopeBlocked(Builder $query): Builder
    {
        return $query->where('category', StatusCategory::Blocked->value);
    }

    public function accentHex(): string
    {
        return match ($this->color) {
            'blue' => '#60A5FA',
            'emerald' => '#34D399',
            'amber' => '#FBBF24',
            'red' => '#F87171',
            'gray' => '#9CA3AF',
            'violet' => '#A78BFA',
            'rose' => '#FB7185',
            default => '#94A3B8',
        };
    }
}
