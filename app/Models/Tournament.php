<?php

namespace App\Models;

use App\Enums\TournamentStatus;
use Database\Factories\TournamentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tournament extends Model
{
    /** @use HasFactory<TournamentFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'tournaments';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'team_id',
        'created_by',
        'name',
        'description',
        'start_date',
        'end_date',
        'venue',
        'city',
        'country',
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
            'team_id' => 'integer',
            'created_by' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => TournamentStatus::class,
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Get the workspace team that owns this tournament.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    /**
     * Get the user who created this tournament.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get tournament basketball team registrations.
     *
     * @return HasMany<TournamentBasketballTeam, $this>
     */
    public function tournamentBasketballTeams(): HasMany
    {
        return $this->hasMany(TournamentBasketballTeam::class, 'tournament_id');
    }

    /**
     * Get basketball teams registered for this tournament.
     *
     * @return BelongsToMany<BasketballTeam, $this>
     */
    public function basketballTeams(): BelongsToMany
    {
        return $this->belongsToMany(BasketballTeam::class, 'tournament_basketball_teams', 'tournament_id', 'basketball_team_id')
            ->withPivot(['registered_at', 'status'])
            ->withTimestamps();
    }

    /**
     * Get the games belonging to this tournament.
     *
     * @return HasMany<Game, $this>
     */
    public function games(): HasMany
    {
        return $this->hasMany(Game::class, 'tournament_id');
    }

    /**
     * Scope query to only include tournaments created by a specific user.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('created_by', $userId);
    }

    /**
     * Scope query to only include tournaments belonging to a specific workspace.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeForWorkspace(Builder $query, int $teamId): Builder
    {
        return $query->where('team_id', $teamId);
    }

    /**
     * Scope query to filter tournaments by status.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeStatus(Builder $query, TournamentStatus|string $status): Builder
    {
        $statusValue = $status instanceof TournamentStatus ? $status->value : $status;

        return $query->where('status', $statusValue);
    }
}
