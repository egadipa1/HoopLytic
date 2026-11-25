<?php

namespace App\Models;

use Database\Factories\TournamentBasketballTeamFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentBasketballTeam extends Model
{
    /** @use HasFactory<TournamentBasketballTeamFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'tournament_basketball_teams';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tournament_id',
        'basketball_team_id',
        'registered_at',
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
            'tournament_id' => 'integer',
            'basketball_team_id' => 'integer',
            'registered_at' => 'datetime',
        ];
    }

    /**
     * Get the tournament for this registration.
     *
     * @return BelongsTo<Tournament, $this>
     */
    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class, 'tournament_id');
    }

    /**
     * Get the basketball team for this registration.
     *
     * @return BelongsTo<BasketballTeam, $this>
     */
    public function basketballTeam(): BelongsTo
    {
        return $this->belongsTo(BasketballTeam::class, 'basketball_team_id');
    }

    /**
     * Scope query to only include active registrations.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'ACTIVE');
    }
}
