<?php

namespace App\Models;

use App\Enums\GameMode;
use App\Enums\GameStatus;
use Database\Factories\GameFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Game extends Model
{
    /** @use HasFactory<GameFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'games';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'team_id',
        'created_by',
        'tournament_id',
        'game_number',
        'competition_name',
        'scheduled_at',
        'venue',
        'city',
        'court',
        'country',
        'game_mode',
        'periods_count',
        'period_duration_seconds',
        'target_score',
        'overtime_target_points',
        'is_overtime',
        'timeout_limit',
        'coach_enabled',
        'status',
        'current_period_number',
        'clock_remaining_seconds',
        'clock_running',
        'clock_updated_at',
        'possession_game_team_id',
        'started_at',
        'finished_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'team_id' => 'integer',
            'created_by' => 'integer',
            'tournament_id' => 'integer',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'clock_updated_at' => 'datetime',
            'game_mode' => GameMode::class,
            'status' => GameStatus::class,
            'is_overtime' => 'boolean',
            'coach_enabled' => 'boolean',
            'clock_running' => 'boolean',
            'periods_count' => 'integer',
            'period_duration_seconds' => 'integer',
            'target_score' => 'integer',
            'overtime_target_points' => 'integer',
            'timeout_limit' => 'integer',
            'current_period_number' => 'integer',
            'clock_remaining_seconds' => 'integer',
            'possession_game_team_id' => 'integer',
        ];
    }

    /**
     * Get the workspace team that owns this game.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    /**
     * Get the user who created this game.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the tournament this game belongs to, if any.
     *
     * @return BelongsTo<Tournament, $this>
     */
    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class, 'tournament_id');
    }

    /**
     * Get both teams playing in this game.
     *
     * @return HasMany<GameTeam, $this>
     */
    public function gameTeams(): HasMany
    {
        return $this->hasMany(GameTeam::class, 'game_id');
    }

    /**
     * Get Team A in this game.
     *
     * @return HasOne<GameTeam, $this>
     */
    public function teamA(): HasOne
    {
        return $this->hasOne(GameTeam::class, 'game_id')->where('side', 'A');
    }

    /**
     * Get Team B in this game.
     *
     * @return HasOne<GameTeam, $this>
     */
    public function teamB(): HasOne
    {
        return $this->hasOne(GameTeam::class, 'game_id')->where('side', 'B');
    }

    /**
     * Get the game team currently in possession of the ball.
     *
     * @return BelongsTo<GameTeam, $this>
     */
    public function possessionGameTeam(): BelongsTo
    {
        return $this->belongsTo(GameTeam::class, 'possession_game_team_id');
    }

    /**
     * Get all game players participating in this game across both teams.
     *
     * @return HasManyThrough<GamePlayer, GameTeam, $this>
     */
    public function gamePlayers(): HasManyThrough
    {
        return $this->hasManyThrough(
            GamePlayer::class,
            GameTeam::class,
            'game_id',
            'game_team_id',
            'id',
            'id'
        );
    }

    /**
     * Get all officials assigned to this game.
     *
     * @return HasMany<GameOfficial, $this>
     */
    public function gameOfficials(): HasMany
    {
        return $this->hasMany(GameOfficial::class, 'game_id');
    }

    /**
     * Get all periods for this game.
     *
     * @return HasMany<GamePeriod, $this>
     */
    public function gamePeriods(): HasMany
    {
        return $this->hasMany(GamePeriod::class, 'game_id');
    }

    /**
     * Get the current period for this game based on current_period_number.
     * Uses a joined subquery to safely support both single query and eager loading.
     *
     * @return HasOne<GamePeriod, $this>
     */
    public function currentPeriod(): HasOne
    {
        return $this->hasOne(GamePeriod::class, 'game_id')
            ->join('games as parent_games', function ($join) {
                $join->on('parent_games.id', '=', 'game_periods.game_id')
                    ->on('parent_games.current_period_number', '=', 'game_periods.period_number');
            })
            ->select('game_periods.*');
    }

    /**
     * Get all plays recorded in this game.
     *
     * @return HasMany<GamePlay, $this>
     */
    public function gamePlays(): HasMany
    {
        return $this->hasMany(GamePlay::class, 'game_id');
    }

    /**
     * Get all game events recorded in this game through plays.
     *
     * @return HasManyThrough<GameEvent, GamePlay, $this>
     */
    public function gameEvents(): HasManyThrough
    {
        return $this->hasManyThrough(
            GameEvent::class,
            GamePlay::class,
            'game_id',
            'play_id',
            'id',
            'id'
        );
    }

    /**
     * Get all possession change logs for this game.
     *
     * @return HasMany<GamePossessionChange, $this>
     */
    public function possessionChanges(): HasMany
    {
        return $this->hasMany(GamePossessionChange::class, 'game_id');
    }

    /**
     * Scope query to only include games created by a specific user.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('created_by', $userId);
    }

    /**
     * Scope query to only include games belonging to a specific workspace.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeForWorkspace(Builder $query, int $teamId): Builder
    {
        return $query->where('team_id', $teamId);
    }

    /**
     * Scope query to only include live games.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', GameStatus::Live->value);
    }

    /**
     * Determine if game is live.
     */
    public function isLive(): bool
    {
        return $this->status === GameStatus::Live;
    }

    /**
     * Determine if game is finished.
     */
    public function isFinished(): bool
    {
        return $this->status === GameStatus::Finished;
    }

    /**
     * Determine if game is a regular game.
     */
    public function isRegular(): bool
    {
        return $this->game_mode === GameMode::Regular;
    }

    /**
     * Determine if game is a tournament game.
     */
    public function isTournament(): bool
    {
        return $this->game_mode === GameMode::Tournament;
    }
}
