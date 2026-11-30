<?php

namespace App\Http\Controllers;

use App\Actions\CreateGameSetup;
use App\Actions\UpdateGameSetup;
use App\Enums\GameStatus;
use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\GameOfficial;
use App\Models\GamePeriod;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use App\Models\Official;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentBasketballTeam;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GameController extends Controller
{
    use ResolvesWorkspace;

    /**
     * Display the active workspace's games.
     */
    public function index(Request $request, string $currentTeam): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $statusFilter = trim((string) $request->query('status', ''));

        $games = Game::query()
            ->forWorkspace($workspace->id)
            ->with([
                'tournament:id,name',
                'gameTeams' => fn ($query) => $query->orderBy('side'),
            ])
            ->withCount('gamePlays')
            ->when($statusFilter !== '', fn ($query) => $query->where('status', $statusFilter))
            ->orderByDesc('id')
            ->get()
            ->map(function (Game $game): array {
                $teamA = $game->gameTeams->firstWhere('side', 'A');
                $teamB = $game->gameTeams->firstWhere('side', 'B');

                return [
                    'id' => $game->id,
                    'gameNumber' => $game->game_number,
                    'competitionName' => $game->competition_name ?? $game->tournament?->name,
                    'tournamentId' => $game->tournament_id,
                    'tournamentName' => $game->tournament?->name,
                    'gameMode' => $game->game_mode->value,
                    'status' => $game->status->value,
                    'scheduledAt' => $game->scheduled_at?->toIso8601String(),
                    'venue' => $game->venue,
                    'court' => $game->court,
                    'canEditSetup' => $this->canEditSetup($game),
                    'canDelete' => $this->canDeleteGame($game),
                    'teamA' => $teamA ? [
                        'name' => $teamA->team_name_snapshot,
                        'shortName' => $teamA->short_name_snapshot,
                        'color' => $teamA->team_color_snapshot ?? '#1E40AF',
                        'score' => (int) $teamA->final_score,
                    ] : null,
                    'teamB' => $teamB ? [
                        'name' => $teamB->team_name_snapshot,
                        'shortName' => $teamB->short_name_snapshot,
                        'color' => $teamB->team_color_snapshot ?? '#DC2626',
                        'score' => (int) $teamB->final_score,
                    ] : null,
                ];
            })
            ->values()
            ->all();

        return Inertia::render('games/Index', [
            'games' => $games,
            'filters' => [
                'status' => $statusFilter,
            ],
            'statuses' => array_map(fn (GameStatus $s): string => $s->value, GameStatus::cases()),
        ]);
    }

    /**
     * Show the Game Setup form for creating a Regular or Tournament game.
     */
    public function create(Request $request, string $currentTeam): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $tournamentId = $request->query('tournament_id');

        return Inertia::render('games/Form', [
            ...$this->setupOptions($workspace->id),
            'game' => null,
            'preselectedTournamentId' => $tournamentId !== null && $tournamentId !== '' ? (int) $tournamentId : null,
        ]);
    }

    /**
     * Store a new game setup via CreateGameSetup.
     */
    public function store(Request $request, string $currentTeam, CreateGameSetup $createGameSetup): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $game = $createGameSetup->execute($request->user(), $request->all(), $workspace);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Game created and ready.'),
        ]);

        return to_route('games.show', [
            'current_team' => $currentTeam,
            'game' => $game->id,
        ]);
    }

    /**
     * Display game details, roster snapshots, officials, and periods.
     */
    public function show(string $currentTeam, Game $game): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($game, $workspace);
        Gate::authorize('view', $game);

        $game->load([
            'tournament:id,name',
            'gameTeams' => fn ($query) => $query->orderBy('side'),
            'gameTeams.gamePlayers' => fn ($query) => $query
                ->orderByDesc('is_starter')
                ->orderBy('jersey_number_snapshot')
                ->orderBy('id'),
            'gameOfficials' => fn ($query) => $query->orderBy('id'),
            'gamePeriods' => fn ($query) => $query->orderBy('period_number'),
            'possessionGameTeam:id,side,team_name_snapshot',
        ]);

        $teamA = $game->gameTeams->firstWhere('side', 'A');
        $teamB = $game->gameTeams->firstWhere('side', 'B');

        return Inertia::render('games/Show', [
            'game' => [
                'id' => $game->id,
                'gameNumber' => $game->game_number,
                'competitionName' => $game->competition_name ?? $game->tournament?->name,
                'tournamentId' => $game->tournament_id,
                'tournamentName' => $game->tournament?->name,
                'gameMode' => $game->game_mode->value,
                'status' => $game->status->value,
                'scheduledAt' => $game->scheduled_at?->toIso8601String(),
                'venue' => $game->venue,
                'city' => $game->city,
                'court' => $game->court,
                'country' => $game->country,
                'periodsCount' => $game->periods_count,
                'periodDurationSeconds' => $game->period_duration_seconds,
                'targetScore' => $game->target_score,
                'overtimeTargetPoints' => $game->overtime_target_points,
                'timeoutLimit' => $game->timeout_limit,
                'initialPossessionSide' => $game->possessionGameTeam?->side,
                'canEditSetup' => $this->canEditSetup($game),
                'canDelete' => $this->canDeleteGame($game),
                'teamA' => $teamA ? $this->formatTeamSnapshot($teamA) : null,
                'teamB' => $teamB ? $this->formatTeamSnapshot($teamB) : null,
                'officials' => $game->gameOfficials->map(fn (GameOfficial $official): array => [
                    'id' => $official->id,
                    'officialId' => $official->official_id,
                    'name' => $official->name_snapshot,
                    'role' => $official->role,
                    'shirtNumber' => $official->shirt_number,
                ])->values()->all(),
                'periods' => $game->gamePeriods->map(fn (GamePeriod $period): array => [
                    'id' => $period->id,
                    'periodNumber' => $period->period_number,
                    'periodType' => $period->period_type->value,
                    'durationSeconds' => $period->duration_seconds,
                    'status' => $period->status->value,
                ])->values()->all(),
            ],
        ]);
    }

    /**
     * Show the Game Setup edit form for unstarted games only.
     */
    public function edit(Request $request, string $currentTeam, Game $game): Response|RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($game, $workspace);
        Gate::authorize('update', $game);

        if (! $this->canEditSetup($game)) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Started or finished games cannot be edited via setup.'),
            ]);

            return to_route('games.show', [
                'current_team' => $currentTeam,
                'game' => $game->id,
            ]);
        }

        $game->load([
            'gameTeams' => fn ($query) => $query->orderBy('side'),
            'gameTeams.gamePlayers' => fn ($query) => $query->orderBy('id'),
            'gameOfficials' => fn ($query) => $query->orderBy('id'),
            'possessionGameTeam:id,side',
        ]);

        $teamA = $game->gameTeams->firstWhere('side', 'A');
        $teamB = $game->gameTeams->firstWhere('side', 'B');

        return Inertia::render('games/Form', [
            ...$this->setupOptions($workspace->id),
            'preselectedTournamentId' => $game->tournament_id,
            'game' => [
                'id' => $game->id,
                'gameMode' => $game->game_mode->value,
                'status' => $game->status->value,
                'tournamentId' => $game->tournament_id,
                'gameNumber' => $game->game_number,
                'competitionName' => $game->competition_name,
                'scheduledAt' => $game->scheduled_at?->format('Y-m-d\TH:i'),
                'venue' => $game->venue,
                'city' => $game->city,
                'court' => $game->court,
                'country' => $game->country,
                'periodsCount' => $game->periods_count,
                'periodDurationSeconds' => $game->period_duration_seconds,
                'targetScore' => $game->target_score,
                'overtimeTargetPoints' => $game->overtime_target_points,
                'timeoutLimit' => $game->timeout_limit,
                'initialPossessionSide' => $game->possessionGameTeam?->side,
                'teams' => [
                    'A' => $teamA ? $this->formatTeamSnapshot($teamA) : null,
                    'B' => $teamB ? $this->formatTeamSnapshot($teamB) : null,
                ],
                'officials' => $game->gameOfficials->map(fn (GameOfficial $official): array => [
                    'official_id' => $official->official_id,
                    'role' => $official->role,
                    'name_snapshot' => $official->name_snapshot,
                    'shirt_number' => $official->shirt_number,
                ])->values()->all(),
            ],
        ]);
    }

    /**
     * Update an unstarted game setup via UpdateGameSetup.
     */
    public function update(
        Request $request,
        string $currentTeam,
        Game $game,
        UpdateGameSetup $updateGameSetup,
    ): RedirectResponse {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($game, $workspace);
        Gate::authorize('update', $game);

        if (! $this->canEditSetup($game)) {
            throw ValidationException::withMessages([
                'status' => 'Started, finished, or cancelled games cannot be edited via setup.',
            ]);
        }

        $updateGameSetup->execute($game, $request->user(), $request->all(), $workspace);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Game setup updated.'),
        ]);

        return to_route('games.show', [
            'current_team' => $currentTeam,
            'game' => $game->id,
        ]);
    }

    /**
     * Delete an unstarted game that has no recorded plays.
     */
    public function destroy(string $currentTeam, Game $game): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($game, $workspace);
        Gate::authorize('delete', $game);

        if (! $this->canDeleteGame($game)) {
            throw ValidationException::withMessages([
                'status' => 'Games that have already started or contain play records cannot be deleted.',
            ]);
        }

        $game->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Game deleted.'),
        ]);

        return to_route('games.index', ['current_team' => $currentTeam]);
    }

    /**
     * Determine whether the game can still be edited via the setup form.
     */
    private function canEditSetup(Game $game): bool
    {
        $hasPlays = $game->game_plays_count !== null
            ? $game->game_plays_count > 0
            : $game->gamePlays()->exists();

        return in_array($game->status, [GameStatus::Draft, GameStatus::Ready], true)
            && $game->started_at === null
            && ! $hasPlays;
    }

    /**
     * Determine whether the game can be safely deleted without losing match history.
     */
    private function canDeleteGame(Game $game): bool
    {
        return $this->canEditSetup($game);
    }

    /**
     * Load regular master teams, tournaments, and officials belonging to the active workspace.
     *
     * @return array<string, mixed>
     */
    private function setupOptions(int $workspaceId): array
    {
        $masterTeams = BasketballTeam::query()
            ->forWorkspace($workspaceId)
            ->regular()
            ->with(['players' => fn ($query) => $query->orderBy('jersey_number')->orderBy('name')])
            ->orderBy('name')
            ->get()
            ->map(fn (BasketballTeam $team): array => [
                'id' => $team->id,
                'name' => $team->name,
                'shortName' => $team->short_name,
                'primaryColor' => $team->primary_color ?? '#1E40AF',
                'secondaryColor' => $team->secondary_color,
                'logo' => $team->logo,
                'players' => $team->players->map(fn (Player $player): array => [
                    'id' => $player->id,
                    'name' => $player->name,
                    'jerseyNumber' => $player->jersey_number,
                    'position' => $player->position,
                    'isCaptain' => $player->is_captain,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        $tournaments = Tournament::query()
            ->forWorkspace($workspaceId)
            ->with([
                'tournamentBasketballTeams' => fn ($query) => $query->active()->orderBy('id'),
                'tournamentBasketballTeams.basketballTeam.players' => fn ($query) => $query
                    ->orderBy('jersey_number')
                    ->orderBy('name'),
            ])
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Tournament $tournament): array => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'venue' => $tournament->venue,
                'city' => $tournament->city,
                'country' => $tournament->country,
                'status' => $tournament->status->value,
                'participants' => $tournament->tournamentBasketballTeams
                    ->filter(fn (TournamentBasketballTeam $reg): bool => $reg->basketballTeam !== null)
                    ->map(fn (TournamentBasketballTeam $reg): array => [
                        'id' => $reg->basketballTeam->id,
                        'name' => $reg->basketballTeam->name,
                        'shortName' => $reg->basketballTeam->short_name,
                        'primaryColor' => $reg->basketballTeam->primary_color ?? '#1E40AF',
                        'secondaryColor' => $reg->basketballTeam->secondary_color,
                        'players' => $reg->basketballTeam->players->map(fn (Player $player): array => [
                            'id' => $player->id,
                            'name' => $player->name,
                            'jerseyNumber' => $player->jersey_number,
                            'position' => $player->position,
                            'isCaptain' => $player->is_captain,
                        ])->values()->all(),
                    ])->values()->all(),
            ])
            ->values()
            ->all();

        $officials = Official::query()
            ->forWorkspace($workspaceId)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(fn (Official $official): array => [
                'id' => $official->id,
                'name' => $official->name,
                'country' => $official->country,
                'refereeLevel' => $official->referee_level,
            ])
            ->values()
            ->all();

        return [
            'masterTeams' => $masterTeams,
            'tournaments' => $tournaments,
            'masterOfficials' => $officials,
        ];
    }

    /**
     * Format a GameTeam snapshot and its players for Show/Edit views.
     *
     * @return array<string, mixed>
     */
    private function formatTeamSnapshot(GameTeam $team): array
    {
        return [
            'id' => $team->id,
            'basketballTeamId' => $team->basketball_team_id,
            'side' => $team->side,
            'teamName' => $team->team_name_snapshot,
            'shortName' => $team->short_name_snapshot,
            'primaryColor' => $team->team_color_snapshot ?? '#1E40AF',
            'secondaryColor' => $team->secondary_color_snapshot,
            'coachName' => $team->coach_name_snapshot,
            'finalScore' => (int) $team->final_score,
            'players' => $team->gamePlayers->map(fn (GamePlayer $player): array => [
                'id' => $player->id,
                'playerId' => $player->player_id,
                'name' => $player->player_name_snapshot,
                'jerseyNumber' => $player->jersey_number_snapshot,
                'position' => $player->position_snapshot,
                'isCaptain' => $player->is_captain,
                'isStarter' => $player->is_starter,
            ])->values()->all(),
        ];
    }
}
