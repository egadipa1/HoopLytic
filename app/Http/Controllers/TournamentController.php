<?php

namespace App\Http\Controllers;

use App\Enums\TournamentStatus;
use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\GameTeam;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentBasketballTeam;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TournamentController extends Controller
{
    use ResolvesWorkspace;

    /**
     * Display the active workspace's tournaments.
     */
    public function index(Request $request, string $currentTeam): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);

        $tournaments = Tournament::query()
            ->forWorkspace($workspace->id)
            ->withCount(['tournamentBasketballTeams', 'games'])
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Tournament $tournament): array => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'description' => $tournament->description,
                'startDate' => $tournament->start_date?->toDateString(),
                'endDate' => $tournament->end_date?->toDateString(),
                'venue' => $tournament->venue,
                'city' => $tournament->city,
                'country' => $tournament->country,
                'status' => $tournament->status->value,
                'teamsCount' => (int) $tournament->tournament_basketball_teams_count,
                'gamesCount' => (int) $tournament->games_count,
            ])
            ->values()
            ->all();

        return Inertia::render('tournaments/Index', [
            'tournaments' => $tournaments,
            'statuses' => array_map(fn (TournamentStatus $s): string => $s->value, TournamentStatus::cases()),
        ]);
    }

    /**
     * Store a newly created tournament.
     */
    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $validated = $this->validateTournament($request);

        $tournament = Tournament::create([
            'team_id' => $workspace->id,
            'created_by' => $request->user()->id,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'venue' => $validated['venue'] ?? null,
            'city' => $validated['city'] ?? null,
            'country' => $validated['country'] ?? null,
            'status' => $validated['status'] ?? TournamentStatus::Draft->value,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Tournament created.'),
        ]);

        return to_route('tournaments.show', [
            'current_team' => $currentTeam,
            'tournament' => $tournament->id,
        ]);
    }

    /**
     * Display tournament details, participants with rosters, and tournament matches.
     */
    public function show(Request $request, string $currentTeam, Tournament $tournament): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($tournament, $workspace);
        Gate::authorize('view', $tournament);

        $tournament->load([
            'tournamentBasketballTeams' => fn ($query) => $query->orderBy('id'),
            'tournamentBasketballTeams.basketballTeam.players' => fn ($query) => $query
                ->orderBy('jersey_number')
                ->orderBy('name'),
            'games' => fn ($query) => $query->orderByDesc('id'),
            'games.gameTeams' => fn ($query) => $query->orderBy('side'),
        ]);

        $registeredTeamIds = $tournament->tournamentBasketballTeams
            ->pluck('basketball_team_id')
            ->all();

        $availableTeams = BasketballTeam::query()
            ->forWorkspace($workspace->id)
            ->whereNotIn('id', $registeredTeamIds)
            ->withCount('players')
            ->orderBy('name')
            ->get()
            ->map(fn (BasketballTeam $team): array => [
                'id' => $team->id,
                'name' => $team->name,
                'shortName' => $team->short_name,
                'primaryColor' => $team->primary_color ?? '#1E40AF',
                'playersCount' => (int) $team->players_count,
            ])
            ->values()
            ->all();

        $participants = $tournament->tournamentBasketballTeams
            ->filter(fn (TournamentBasketballTeam $reg): bool => $reg->basketballTeam !== null)
            ->map(function (TournamentBasketballTeam $reg): array {
                /** @var BasketballTeam $team */
                $team = $reg->basketballTeam;

                return [
                    'registrationId' => $reg->id,
                    'basketballTeamId' => $team->id,
                    'name' => $team->name,
                    'shortName' => $team->short_name,
                    'primaryColor' => $team->primary_color ?? '#1E40AF',
                    'secondaryColor' => $team->secondary_color,
                    'logo' => $team->logo,
                    'isRegularTeam' => $team->is_regular_team,
                    'status' => $reg->status,
                    'registeredAt' => $reg->registered_at?->toIso8601String(),
                    'players' => $team->players->map(fn (Player $player): array => [
                        'id' => $player->id,
                        'name' => $player->name,
                        'jerseyNumber' => $player->jersey_number,
                        'position' => $player->position,
                        'isCaptain' => $player->is_captain,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();

        $games = $tournament->games->map(function (Game $game): array {
            $teamA = $game->gameTeams->firstWhere('side', 'A');
            $teamB = $game->gameTeams->firstWhere('side', 'B');

            return [
                'id' => $game->id,
                'gameNumber' => $game->game_number,
                'status' => $game->status->value,
                'scheduledAt' => $game->scheduled_at?->toIso8601String(),
                'venue' => $game->venue,
                'court' => $game->court,
                'teamAName' => $teamA?->team_name_snapshot ?? 'Team A',
                'teamAScore' => (int) ($teamA?->final_score ?? 0),
                'teamAColor' => $teamA?->team_color_snapshot ?? '#1E40AF',
                'teamBName' => $teamB?->team_name_snapshot ?? 'Team B',
                'teamBScore' => (int) ($teamB?->final_score ?? 0),
                'teamBColor' => $teamB?->team_color_snapshot ?? '#DC2626',
            ];
        })->values()->all();

        return Inertia::render('tournaments/Show', [
            'tournament' => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'description' => $tournament->description,
                'startDate' => $tournament->start_date?->toDateString(),
                'endDate' => $tournament->end_date?->toDateString(),
                'venue' => $tournament->venue,
                'city' => $tournament->city,
                'country' => $tournament->country,
                'status' => $tournament->status->value,
            ],
            'participants' => $participants,
            'availableTeams' => $availableTeams,
            'games' => $games,
            'statuses' => array_map(fn (TournamentStatus $s): string => $s->value, TournamentStatus::cases()),
        ]);
    }

    /**
     * Update an existing tournament.
     */
    public function update(Request $request, string $currentTeam, Tournament $tournament): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($tournament, $workspace);
        Gate::authorize('update', $tournament);

        $validated = $this->validateTournament($request);

        $tournament->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'venue' => $validated['venue'] ?? null,
            'city' => $validated['city'] ?? null,
            'country' => $validated['country'] ?? null,
            'status' => $validated['status'] ?? $tournament->status->value,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Tournament updated.'),
        ]);

        return back();
    }

    /**
     * Soft-delete a tournament while preserving historical match snapshots.
     */
    public function destroy(string $currentTeam, Tournament $tournament): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($tournament, $workspace);
        Gate::authorize('delete', $tournament);

        $tournament->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Tournament deleted.'),
        ]);

        return to_route('tournaments.index', ['current_team' => $currentTeam]);
    }

    /**
     * Register an owned BasketballTeam as an active participant in the tournament.
     */
    public function addParticipant(Request $request, string $currentTeam, Tournament $tournament): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($tournament, $workspace);
        Gate::authorize('update', $tournament);

        $validated = $request->validate([
            'basketball_team_id' => ['required', 'integer'],
        ]);

        $team = BasketballTeam::query()->find((int) $validated['basketball_team_id']);

        if ($team === null) {
            throw ValidationException::withMessages([
                'basketball_team_id' => 'The selected basketball team does not exist.',
            ]);
        }

        if ($team->team_id !== $workspace->id) {
            abort(403, 'You are not authorized to register a basketball team from another workspace.');
        }

        $exists = TournamentBasketballTeam::query()
            ->where('tournament_id', $tournament->id)
            ->where('basketball_team_id', $team->id)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'basketball_team_id' => 'This team is already registered in the tournament.',
            ]);
        }

        TournamentBasketballTeam::create([
            'tournament_id' => $tournament->id,
            'basketball_team_id' => $team->id,
            'registered_at' => now(),
            'status' => 'ACTIVE',
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __(':team added to tournament.', ['team' => $team->name]),
        ]);

        return back();
    }

    /**
     * Remove a participant team from the tournament if no tournament matches reference it.
     */
    public function removeParticipant(
        string $currentTeam,
        Tournament $tournament,
        BasketballTeam $basketballTeam,
    ): RedirectResponse {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($tournament, $workspace);
        $this->ensureInWorkspace($basketballTeam, $workspace);
        Gate::authorize('update', $tournament);

        $usedInMatches = GameTeam::query()
            ->where('basketball_team_id', $basketballTeam->id)
            ->whereHas('game', fn ($query) => $query->where('tournament_id', $tournament->id))
            ->exists();

        if ($usedInMatches) {
            throw ValidationException::withMessages([
                'participant' => 'Cannot remove a team that is already assigned to a tournament game.',
            ]);
        }

        TournamentBasketballTeam::query()
            ->where('tournament_id', $tournament->id)
            ->where('basketball_team_id', $basketballTeam->id)
            ->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Participant removed from tournament.'),
        ]);

        return back();
    }

    /**
     * Create a new tournament-scoped BasketballTeam and register it in this tournament.
     */
    public function createParticipantTeam(Request $request, string $currentTeam, Tournament $tournament): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($tournament, $workspace);
        Gate::authorize('update', $tournament);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'short_name' => ['nullable', 'string', 'max:5'],
            'primary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => ['nullable', 'string', 'max:255'],
        ]);

        $team = BasketballTeam::create([
            'team_id' => $workspace->id,
            'user_id' => $request->user()->id,
            'name' => $validated['name'],
            'short_name' => $validated['short_name'] ?? null,
            'primary_color' => $validated['primary_color'],
            'secondary_color' => $validated['secondary_color'] ?? null,
            'logo' => $validated['logo'] ?? null,
            'is_regular_team' => false,
        ]);

        TournamentBasketballTeam::create([
            'tournament_id' => $tournament->id,
            'basketball_team_id' => $team->id,
            'registered_at' => now(),
            'status' => 'ACTIVE',
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __(':team created and registered for this tournament.', ['team' => $team->name]),
        ]);

        return back();
    }

    /**
     * Update a participating basketball team's identity from the tournament context.
     */
    public function updateParticipantTeam(
        Request $request,
        string $currentTeam,
        Tournament $tournament,
        BasketballTeam $basketballTeam,
    ): RedirectResponse {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($tournament, $workspace);
        $this->ensureInWorkspace($basketballTeam, $workspace);
        Gate::authorize('update', $tournament);
        $this->ensureTeamRegisteredInTournament($tournament, $basketballTeam);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'short_name' => ['nullable', 'string', 'max:5'],
            'primary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => ['nullable', 'string', 'max:255'],
        ]);

        $basketballTeam->update([
            'name' => $validated['name'],
            'short_name' => $validated['short_name'] ?? null,
            'primary_color' => $validated['primary_color'],
            'secondary_color' => $validated['secondary_color'] ?? null,
            'logo' => $validated['logo'] ?? null,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Participant team updated.'),
        ]);

        return back();
    }

    /**
     * Explicitly mark a tournament participant team as available for Regular Games in the same workspace.
     */
    public function saveParticipantForRegular(
        string $currentTeam,
        Tournament $tournament,
        BasketballTeam $basketballTeam,
    ): RedirectResponse {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($tournament, $workspace);
        $this->ensureInWorkspace($basketballTeam, $workspace);
        Gate::authorize('update', $tournament);
        $this->ensureTeamRegisteredInTournament($tournament, $basketballTeam);

        $basketballTeam->update(['is_regular_team' => true]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __(':team saved for Regular Games in this workspace.', ['team' => $basketballTeam->name]),
        ]);

        return back();
    }

    /**
     * Add a player to a tournament participant team's roster.
     */
    public function addParticipantPlayer(
        Request $request,
        string $currentTeam,
        Tournament $tournament,
        BasketballTeam $basketballTeam,
    ): RedirectResponse {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($tournament, $workspace);
        $this->ensureInWorkspace($basketballTeam, $workspace);
        Gate::authorize('update', $tournament);
        $this->ensureTeamRegisteredInTournament($tournament, $basketballTeam);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'jersey_number' => [
                'required',
                'string',
                'max:4',
                Rule::unique('players', 'jersey_number')
                    ->where(fn ($query) => $query
                        ->where('basketball_team_id', $basketballTeam->id)
                        ->whereNull('deleted_at')),
            ],
            'position' => ['nullable', 'string', 'max:50'],
            'is_captain' => ['nullable', 'boolean'],
        ]);

        Player::create([
            'basketball_team_id' => $basketballTeam->id,
            'name' => $validated['name'],
            'jersey_number' => $validated['jersey_number'],
            'position' => $validated['position'] ?? null,
            'is_captain' => (bool) ($validated['is_captain'] ?? false),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Player added to :team.', ['team' => $basketballTeam->name]),
        ]);

        return back();
    }

    /**
     * Remove (soft-delete) a player from a tournament participant team's roster.
     */
    public function removeParticipantPlayer(
        string $currentTeam,
        Tournament $tournament,
        BasketballTeam $basketballTeam,
        Player $player,
    ): RedirectResponse {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($tournament, $workspace);
        $this->ensureInWorkspace($basketballTeam, $workspace);
        Gate::authorize('update', $tournament);
        $this->ensureTeamRegisteredInTournament($tournament, $basketballTeam);

        abort_if($player->basketball_team_id !== $basketballTeam->id, 403);

        $player->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Player removed from roster.'),
        ]);

        return back();
    }

    /**
     * Ensure the given basketball team is registered in the tournament.
     */
    private function ensureTeamRegisteredInTournament(Tournament $tournament, BasketballTeam $basketballTeam): void
    {
        $isRegistered = TournamentBasketballTeam::query()
            ->where('tournament_id', $tournament->id)
            ->where('basketball_team_id', $basketballTeam->id)
            ->exists();

        abort_if(! $isRegistered, 403, 'This basketball team is not registered in the tournament.');
    }

    /**
     * Validate tournament payload.
     *
     * @return array<string, mixed>
     */
    private function validateTournament(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'venue' => ['nullable', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(TournamentStatus::class)],
        ]);
    }
}
