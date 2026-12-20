<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamRoundSignal extends Model
{
    use HasUlids;

    protected $fillable = [
        'round_id',
        'player_id',
        'team_member_id',
        'confidence',
        'vote_double',
    ];

    protected $casts = [
        'vote_double' => 'boolean',
    ];

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(TeamMember::class, 'team_member_id');
    }
}
