<?php

namespace App\Models;

use Database\Factories\BasketballTeamFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BasketballTeam extends Model
{
    /** @use HasFactory<BasketballTeamFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'basketball_teams';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'team_id',
        'user_id',
        'name',
        'short_name',
        'primary_color',
        'secondary_color',
        'logo',
        'is_regular_team',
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
            'user_id' => 'integer',
            'is_regular_team' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Get the workspace team that owns this basketball team.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    /**
     * Get the user who owns this basketball team.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the players belonging to this basketball team.
     *
     * @return HasMany<Player, $this>
     */
    public function players(): HasMany
    {
        return $this->hasMany(Player::class, 'basketball_team_id');
    }

    /**
     * Get the tournament registrations for this basketball team.
     *
     * @return HasMany<TournamentBasketballTeam, $this>
     */
    public function tournamentRegistrations(): HasMany
    {
        return $this->hasMany(TournamentBasketballTeam::class, 'basketball_team_id');
    }

    /**
     * Get the tournaments this basketball team has participated in.
     *
     * @return BelongsToMany<Tournament, $this>
     */
    public function tournaments(): BelongsToMany
    {
        return $this->belongsToMany(Tournament::class, 'tournament_basketball_teams', 'basketball_team_id', 'tournament_id')
            ->withPivot(['registered_at', 'status'])
            ->withTimestamps();
    }

    /**
     * Get the game team instances referencing this team.
     *
     * @return HasMany<GameTeam, $this>
     */
    public function gameTeams(): HasMany
    {
        return $this->hasMany(GameTeam::class, 'basketball_team_id');
    }

    /**
     * Scope query to only include teams owned by a specific user.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope query to only include basketball teams belonging to a specific workspace.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeForWorkspace(Builder $query, int $teamId): Builder
    {
        return $query->where('team_id', $teamId);
    }

    /**
     * Scope query to only include basketball teams saved for regular games.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeRegular(Builder $query): Builder
    {
        return $query->where('is_regular_team', true);
    }
}
