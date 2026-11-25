<?php

namespace App\Models;

use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'players';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'basketball_team_id',
        'name',
        'jersey_number',
        'photo',
        'position',
        'is_captain',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'basketball_team_id' => 'integer',
            'is_captain' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Get the basketball team this player belongs to.
     *
     * @return BelongsTo<BasketballTeam, $this>
     */
    public function basketballTeam(): BelongsTo
    {
        return $this->belongsTo(BasketballTeam::class, 'basketball_team_id');
    }

    /**
     * Alias for basketballTeam.
     *
     * @return BelongsTo<BasketballTeam, $this>
     */
    public function team(): BelongsTo
    {
        return $this->basketballTeam();
    }

    /**
     * Get the game appearances for this player.
     *
     * @return HasMany<GamePlayer, $this>
     */
    public function gamePlayers(): HasMany
    {
        return $this->hasMany(GamePlayer::class, 'player_id');
    }

    /**
     * Scope query to only include captain players.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeCaptains(Builder $query): Builder
    {
        return $query->where('is_captain', true);
    }

    /**
     * Get full display name with jersey number.
     *
     * @return Attribute<string, never>
     */
    protected function fullDisplayName(): Attribute
    {
        return Attribute::make(
            get: fn (): string => "#{$this->jersey_number} {$this->name}"
        );
    }
}
