<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamSuggestionVote extends Model
{
    use HasUlids;

    protected $fillable = [
        'round_id',
        'team_suggestion_id',
        'team_member_id',
        'rank',
    ];

    protected $casts = [
        'rank' => 'integer',
    ];

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    public function suggestion(): BelongsTo
    {
        return $this->belongsTo(TeamSuggestion::class, 'team_suggestion_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(TeamMember::class, 'team_member_id');
    }
}
