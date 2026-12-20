<?php

namespace App\Models;

use App\Services\PlayerConnectionService;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamMember extends Model
{
    use HasUlids;

    protected $fillable = [
        'game_id',
        'player_id',
        'name',
        'session_token',
        'user_agent',
        'last_seen_at',
        'removed_at',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'removed_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * The team seat (Player model) this member belongs to.
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_id');
    }

    public function isActive(): bool
    {
        return $this->removed_at === null;
    }

    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    public function isConnected(): bool
    {
        if (!$this->last_seen_at) {
            return false;
        }

        return $this->last_seen_at->gt(now()->subSeconds(PlayerConnectionService::TIMEOUT_SECONDS));
    }
}
