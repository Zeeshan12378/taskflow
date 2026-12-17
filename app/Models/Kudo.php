<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A short thank-you from one teammate to another.
 *
 * @property int $team_id
 * @property int $giver_id
 * @property int $receiver_id
 * @property string $message
 */
class Kudo extends Model
{
    protected $table = 'kudos';

    protected $fillable = ['team_id', 'giver_id', 'receiver_id', 'message'];

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'giver_id');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }
}
