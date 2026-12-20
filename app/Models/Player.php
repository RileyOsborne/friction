<?php

namespace App\Models;

use App\Services\PlayerConnectionService;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $game_id
 * @property string $name
 * @property string $color
 * @property int $position
 * @property int $total_score
 * @property bool $double_used
 * @property \Illuminate\Support\Carbon|null $removed_at
 * @property-read \App\Models\Game $game
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\PlayerAnswer> $playerAnswers
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\PlayerSession> $sessions
 */
class Player extends Model
{
    use HasFactory, HasUlids;

    /**
     * Curated 12-color maximally distinct TV-legible player palette (min pairwise CIELAB dE >= 35.7).
     */
    public const COLOR_PALETTE = [
        '#22D3EE' => 'Cyan',
        '#2563EB' => 'Blue',
        '#9333EA' => 'Purple',
        '#F472B6' => 'Pink',
        '#DC2626' => 'Red',
        '#FF7A00' => 'Orange',
        '#FDE047' => 'Yellow',
        '#84CC16' => 'Lime',
        '#16A34A' => 'Green',
        '#D6A77A' => 'Sand',
        '#94A3B8' => 'Silver',
        '#FFFFFF' => 'White',
    ];

    /**
     * Pick the first unused color from the palette, falling back to the first swatch.
     *
     * @param iterable<string> $usedColors
     */
    public static function nextAvailableColor(iterable $usedColors = []): string
    {
        $used = [];
        foreach ($usedColors as $c) {
            if (is_string($c)) {
                $used[strtoupper(trim($c))] = true;
            }
        }

        foreach (array_keys(self::COLOR_PALETTE) as $hex) {
            if (!isset($used[strtoupper($hex)])) {
                return $hex;
            }
        }

        return array_key_first(self::COLOR_PALETTE);
    }

    protected $fillable = [
        'game_id',
        'name',
        'color',
        'position',
        'total_score',
        'double_used',
        'removed_at',
    ];

    protected $casts = [
        'total_score' => 'integer',
        'double_used' => 'boolean',
        'removed_at' => 'datetime',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\PlayerAnswer, $this>
     */
    public function playerAnswers(): HasMany
    {
        return $this->hasMany(PlayerAnswer::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\PlayerSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(PlayerSession::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\TeamMember, $this>
     */
    public function teamMembers(): HasMany
    {
        return $this->hasMany(TeamMember::class, 'player_id');
    }

    public function activeTeamMembers()
    {
        return $this->teamMembers()->whereNull('removed_at');
    }

    /**
     * Check if player can use their double.
     * Counts doubles already used against the game's doubles_per_player limit.
     */
    public function canUseDouble(): bool
    {
        $doublesUsed = $this->playerAnswers()
            ->whereHas('round', fn($q) => $q->where('game_id', $this->game_id))
            ->where('was_doubled', true)
            ->count();

        return $doublesUsed < $this->game->doubles_per_player;
    }

    /**
     * Get the number of doubles remaining for this player.
     */
    public function doublesRemaining(): int
    {
        $doublesUsed = $this->playerAnswers()
            ->whereHas('round', fn($q) => $q->where('game_id', $this->game_id))
            ->where('was_doubled', true)
            ->count();

        return max(0, $this->game->doubles_per_player - $doublesUsed);
    }

    /**
     * All connection-related methods delegate to the service for single source of truth.
     */
    public function isGmCreated(): bool
    {
        return app(PlayerConnectionService::class)->isGmCreated($this);
    }

    public function isConnected(): bool
    {
        return app(PlayerConnectionService::class)->isConnected($this);
    }

    public function isActive(): bool
    {
        return app(PlayerConnectionService::class)->isActive($this);
    }

    public function isAvailableToClaim(): bool
    {
        return app(PlayerConnectionService::class)->isAvailableToClaim($this);
    }

    /**
     * Is this player currently under GM control?
     * True if GM-created OR self-registered but disconnected during gameplay.
     */
    public function isGmControlled(): bool
    {
        return app(PlayerConnectionService::class)->isGmControlled($this);
    }

    /**
     * Has this player been removed from the game by the GM?
     */
    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }
}
