<?php

namespace App\Models;

use App\Enums\PossessionChangeSource;
use Database\Factories\GamePossessionChangeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GamePossessionChange extends Model
{
    /** @use HasFactory<GamePossessionChangeFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'game_possession_changes';

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'game_id',
        'play_id',
        'game_period_id',
        'clock_seconds',
        'from_game_team_id',
        'to_game_team_id',
        'change_source',
        'reason',
        'created_by',
        'created_at',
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
            'play_id' => 'integer',
            'game_period_id' => 'integer',
            'clock_seconds' => 'integer',
            'from_game_team_id' => 'integer',
            'to_game_team_id' => 'integer',
            'change_source' => PossessionChangeSource::class,
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Get the game this possession change occurred in.
     *
     * @return BelongsTo<Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class, 'game_id');
    }

    /**
     * Get the play associated with this possession change, if any.
     *
     * @return BelongsTo<GamePlay, $this>
     */
    public function gamePlay(): BelongsTo
    {
        return $this->belongsTo(GamePlay::class, 'play_id');
    }

    /**
     * Get the game period this possession change occurred in.
     *
     * @return BelongsTo<GamePeriod, $this>
     */
    public function gamePeriod(): BelongsTo
    {
        return $this->belongsTo(GamePeriod::class, 'game_period_id');
    }

    /**
     * Get the team from which possession changed.
     *
     * @return BelongsTo<GameTeam, $this>
     */
    public function fromTeam(): BelongsTo
    {
        return $this->belongsTo(GameTeam::class, 'from_game_team_id');
    }

    /**
     * Get the team that gained possession.
     *
     * @return BelongsTo<GameTeam, $this>
     */
    public function toTeam(): BelongsTo
    {
        return $this->belongsTo(GameTeam::class, 'to_game_team_id');
    }

    /**
     * Get the user who recorded this possession change, if manual/recorded.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scope query to only include possession changes for a specific game.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeForGame(Builder $query, int $gameId): Builder
    {
        return $query->where('game_id', $gameId)->orderBy('id');
    }
}
