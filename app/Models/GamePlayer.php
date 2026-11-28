<?php

namespace App\Models;

use Database\Factories\GamePlayerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GamePlayer extends Model
{
    /** @use HasFactory<GamePlayerFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'game_players';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'game_team_id',
        'player_id',
        'player_name_snapshot',
        'jersey_number_snapshot',
        'photo_snapshot',
        'position_snapshot',
        'is_captain',
        'is_starter',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'game_team_id' => 'integer',
            'player_id' => 'integer',
            'is_captain' => 'boolean',
            'is_starter' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the game team this roster player belongs to.
     *
     * @return BelongsTo<GameTeam, $this>
     */
    public function gameTeam(): BelongsTo
    {
        return $this->belongsTo(GameTeam::class, 'game_team_id');
    }

    /**
     * Get the source player model, if not a temporary ad-hoc player.
     *
     * @return BelongsTo<Player, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_id');
    }

    /**
     * Get all primary/credited events performed by this player.
     *
     * @return HasMany<GameEvent, $this>
     */
    public function gameEvents(): HasMany
    {
        return $this->hasMany(GameEvent::class, 'game_player_id');
    }

    /**
     * Get all events where this player is the related actor (assist, foul drawn, etc.).
     *
     * @return HasMany<GameEvent, $this>
     */
    public function relatedGameEvents(): HasMany
    {
        return $this->hasMany(GameEvent::class, 'related_game_player_id');
    }

    /**
     * Scope query to only include starting players.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeStarters(Builder $query): Builder
    {
        return $query->where('is_starter', true);
    }

    /**
     * Scope query to only include active players.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Determine if this is a temporary player without a master Player record.
     */
    public function isTemporary(): bool
    {
        return $this->player_id === null;
    }

    /**
     * Get the full display name with jersey number snapshot.
     *
     * @return Attribute<string, never>
     */
    protected function fullDisplayName(): Attribute
    {
        return Attribute::make(
            get: fn (): string => "#{$this->jersey_number_snapshot} {$this->player_name_snapshot}"
        );
    }
}
