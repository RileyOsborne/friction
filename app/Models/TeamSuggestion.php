<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeamSuggestion extends Model
{
    use HasUlids;

    protected $fillable = [
        'round_id',
        'player_id',
        'team_member_id',
        'text',
        'confidence',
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

    public function votes(): HasMany
    {
        return $this->hasMany(TeamSuggestionVote::class);
    }
}
