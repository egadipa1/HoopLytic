<?php

namespace App\Http\Controllers;

use App\Enums\TournamentStatus;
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
    /**
     * Display the authenticated user's tournaments.
     */
    public function index(Request $request, string $currentTeam): Response
    {
        $user = $request->user();

        $tournaments = Tournament::query()
            ->forUser($user->id)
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
        $validated = $this->validateTournament($request);

        $tournament = Tournament::create([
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
            ->forUser($request->user()->id)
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

        if ($team->user_id !== $request->user()->id) {
            abort(403, 'You are not authorized to register this basketball team.');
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
