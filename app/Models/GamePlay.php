<?php

namespace App\Models;

use App\Enums\EventRole;
use Database\Factories\GamePlayFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GamePlay extends Model
{
    /** @use HasFactory<GamePlayFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'game_plays';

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
        'game_period_id',
        'sequence_number',
        'clock_seconds',
        'score_team_a_before',
        'score_team_b_before',
        'score_team_a_after',
        'score_team_b_after',
        'possession_before_game_team_id',
        'possession_after_game_team_id',
        'idempotency_key',
        'created_by',
        'created_at',
        'voided_at',
        'correction_reason',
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
            'game_period_id' => 'integer',
            'sequence_number' => 'integer',
            'clock_seconds' => 'integer',
            'score_team_a_before' => 'integer',
            'score_team_b_before' => 'integer',
            'score_team_a_after' => 'integer',
            'score_team_b_after' => 'integer',
            'possession_before_game_team_id' => 'integer',
            'possession_after_game_team_id' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * Get the game this play belongs to.
     *
     * @return BelongsTo<Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class, 'game_id');
    }

    /**
     * Get the period this play occurred in.
     *
     * @return BelongsTo<GamePeriod, $this>
     */
    public function gamePeriod(): BelongsTo
    {
        return $this->belongsTo(GamePeriod::class, 'game_period_id');
    }

    /**
     * Get the operator/user who recorded this play.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the team that had possession before this play.
     *
     * @return BelongsTo<GameTeam, $this>
     */
    public function possessionBefore(): BelongsTo
    {
        return $this->belongsTo(GameTeam::class, 'possession_before_game_team_id');
    }

    /**
     * Get the team that had possession after this play.
     *
     * @return BelongsTo<GameTeam, $this>
     */
    public function possessionAfter(): BelongsTo
    {
        return $this->belongsTo(GameTeam::class, 'possession_after_game_team_id');
    }

    /**
     * Get all game events recorded under this play.
     *
     * @return HasMany<GameEvent, $this>
     */
    public function gameEvents(): HasMany
    {
        return $this->hasMany(GameEvent::class, 'play_id');
    }

    /**
     * Get all primary events under this play.
     *
     * @return HasMany<GameEvent, $this>
     */
    public function primaryEvents(): HasMany
    {
        return $this->hasMany(GameEvent::class, 'play_id')->where('event_role', EventRole::Primary->value);
    }

    /**
     * Helper to get the first primary event of this play, if available.
     */
    public function primaryEvent(): ?GameEvent
    {
        return $this->primaryEvents->first();
    }

    /**
     * Get possession changes initiated by this play.
     *
     * @return HasMany<GamePossessionChange, $this>
     */
    public function possessionChanges(): HasMany
    {
        return $this->hasMany(GamePossessionChange::class, 'play_id');
    }

    /**
     * Scope query to only include active (non-voided) plays.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }

    /**
     * Scope query to only include voided plays.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeVoided(Builder $query): Builder
    {
        return $query->whereNotNull('voided_at');
    }

    /**
     * Determine if this play has been voided / corrected.
     */
    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }
}
