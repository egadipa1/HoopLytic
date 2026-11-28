<?php

namespace App\Models;

use App\Enums\EventRole;
use App\Enums\EventType;
use Database\Factories\GameEventFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameEvent extends Model
{
    /** @use HasFactory<GameEventFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'game_events';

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
        'play_id',
        'game_team_id',
        'game_player_id',
        'event_role',
        'event_type',
        'event_subtype',
        'related_game_player_id',
        'shot_value',
        'points_awarded',
        'result',
        'court_x',
        'court_y',
        'sequence_number',
        'metadata',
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
            'play_id' => 'integer',
            'game_team_id' => 'integer',
            'game_player_id' => 'integer',
            'related_game_player_id' => 'integer',
            'event_role' => EventRole::class,
            'event_type' => EventType::class,
            'shot_value' => 'integer',
            'points_awarded' => 'integer',
            'court_x' => 'float',
            'court_y' => 'float',
            'sequence_number' => 'integer',
            'metadata' => 'array',
            'created_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * Get the play this event is part of.
     *
     * @return BelongsTo<GamePlay, $this>
     */
    public function gamePlay(): BelongsTo
    {
        return $this->belongsTo(GamePlay::class, 'play_id');
    }

    /**
     * Get the team credited with this event.
     *
     * @return BelongsTo<GameTeam, $this>
     */
    public function gameTeam(): BelongsTo
    {
        return $this->belongsTo(GameTeam::class, 'game_team_id');
    }

    /**
     * Get the player credited with this event.
     *
     * @return BelongsTo<GamePlayer, $this>
     */
    public function gamePlayer(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'game_player_id');
    }

    /**
     * Get the secondary/related player for this event (e.g. assist giver, foul victim).
     *
     * @return BelongsTo<GamePlayer, $this>
     */
    public function relatedGamePlayer(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'related_game_player_id');
    }

    /**
     * Scope query to only include active (non-voided) events.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }

    /**
     * Scope query to only include PRIMARY events.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopePrimary(Builder $query): Builder
    {
        return $query->where('event_role', EventRole::Primary->value);
    }

    /**
     * Scope query to made shot events.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeMade(Builder $query): Builder
    {
        return $query->where('event_role', EventRole::Primary->value)
            ->where('event_type', EventType::Made->value);
    }

    /**
     * Scope query to missed shot events.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeMissed(Builder $query): Builder
    {
        return $query->where('event_role', EventRole::Primary->value)
            ->where('event_type', EventType::Missed->value);
    }

    /**
     * Scope query to foul events.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeFouls(Builder $query): Builder
    {
        return $query->where('event_type', EventType::Foul->value);
    }

    /**
     * Scope query to turnover events.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeTurnovers(Builder $query): Builder
    {
        return $query->where('event_type', EventType::Turnover->value);
    }

    /**
     * Determine if this event is the primary event of a play.
     */
    public function isPrimary(): bool
    {
        return $this->event_role === EventRole::Primary;
    }

    /**
     * Determine if this event has been voided.
     */
    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }
}
