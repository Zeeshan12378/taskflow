<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A daily update a member posted to their team.
 *
 * @property int $team_id
 * @property int $user_id
 * @property Carbon $posted_on
 * @property string $body
 */
class TeamCheckIn extends Model
{
    protected $fillable = ['team_id', 'user_id', 'posted_on', 'body'];

    protected function casts(): array
    {
        return ['posted_on' => 'date'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
