<?php

namespace App\Models;

use App\Enums\PeriodStatus;
use App\Enums\PeriodType;
use Database\Factories\GamePeriodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GamePeriod extends Model
{
    /** @use HasFactory<GamePeriodFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'game_periods';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'game_id',
        'period_number',
        'period_type',
        'duration_seconds',
        'started_at',
        'ended_at',
        'status',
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
            'period_number' => 'integer',
            'duration_seconds' => 'integer',
            'period_type' => PeriodType::class,
            'status' => PeriodStatus::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * Get the game this period belongs to.
     *
     * @return BelongsTo<Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class, 'game_id');
    }

    /**
     * Get all plays recorded within this period.
     *
     * @return HasMany<GamePlay, $this>
     */
    public function gamePlays(): HasMany
    {
        return $this->hasMany(GamePlay::class, 'game_period_id');
    }

    /**
     * Get all possession change logs in this period.
     *
     * @return HasMany<GamePossessionChange, $this>
     */
    public function possessionChanges(): HasMany
    {
        return $this->hasMany(GamePossessionChange::class, 'game_period_id');
    }

    /**
     * Determine if this period is overtime.
     */
    public function isOvertime(): bool
    {
        return $this->period_type === PeriodType::Overtime;
    }

    /**
     * Determine if this period is regulation.
     */
    public function isRegulation(): bool
    {
        return $this->period_type === PeriodType::Regulation;
    }

    /**
     * Determine if this period is currently live.
     */
    public function isLive(): bool
    {
        return $this->status === PeriodStatus::Live;
    }
}
