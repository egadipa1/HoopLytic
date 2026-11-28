<?php

namespace App\Models;

use Database\Factories\GameTeamFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameTeam extends Model
{
    /** @use HasFactory<GameTeamFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'game_teams';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'game_id',
        'basketball_team_id',
        'side',
        'team_name_snapshot',
        'short_name_snapshot',
        'team_color_snapshot',
        'secondary_color_snapshot',
        'logo_snapshot',
        'coach_name_snapshot',
        'final_score',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'game_id' => 'integer',
            'basketball_team_id' => 'integer',
            'final_score' => 'integer',
        ];
    }

    /**
     * Get the game this team participated in.
     *
     * @return BelongsTo<Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class, 'game_id');
    }

    /**
     * Get the source basketball team, if not a temporary ad-hoc team.
     *
     * @return BelongsTo<BasketballTeam, $this>
     */
    public function basketballTeam(): BelongsTo
    {
        return $this->belongsTo(BasketballTeam::class, 'basketball_team_id');
    }

    /**
     * Get all roster players registered for this team in the game.
     *
     * @return HasMany<GamePlayer, $this>
     */
    public function gamePlayers(): HasMany
    {
        return $this->hasMany(GamePlayer::class, 'game_team_id');
    }

    /**
     * Get all events credited to this game team.
     *
     * @return HasMany<GameEvent, $this>
     */
    public function gameEvents(): HasMany
    {
        return $this->hasMany(GameEvent::class, 'game_team_id');
    }

    /**
     * Get possession changes where this team lost the ball.
     *
     * @return HasMany<GamePossessionChange, $this>
     */
    public function possessionChangesFrom(): HasMany
    {
        return $this->hasMany(GamePossessionChange::class, 'from_game_team_id');
    }

    /**
     * Get possession changes where this team gained the ball.
     *
     * @return HasMany<GamePossessionChange, $this>
     */
    public function possessionChangesTo(): HasMany
    {
        return $this->hasMany(GamePossessionChange::class, 'to_game_team_id');
    }

    /**
     * Determine if this team is Side A.
     */
    public function isSideA(): bool
    {
        return $this->side === 'A';
    }

    /**
     * Determine if this team is Side B.
     */
    public function isSideB(): bool
    {
        return $this->side === 'B';
    }

    /**
     * Determine if this is a temporary / ad-hoc team (not linked to master basketball_teams).
     */
    public function isTemporary(): bool
    {
        return $this->basketball_team_id === null;
    }
}
