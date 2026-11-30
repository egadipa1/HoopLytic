<?php

namespace App\Http\Controllers;

use App\Enums\GameStatus;
use App\Enums\TournamentStatus;
use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\Official;
use App\Models\Player;
use App\Models\TeamInvitation;
use App\Models\Tournament;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use ResolvesWorkspace;

    public function __invoke(Request $request, string $currentTeam): Response
    {
        $user = $request->user();
        $workspace = $this->resolveWorkspace($currentTeam);
        $email = strtolower($user->email);

        $pendingInvitations = TeamInvitation::query()
            ->with(['inviter', 'team'])
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereNull('accepted_at')
            ->where(fn ($query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>=', now()))
            ->latest()
            ->get()
            ->map(fn (TeamInvitation $invitation) => [
                'code' => $invitation->code,
                'inviterName' => $invitation->inviter->name,
                'team' => [
                    'name' => $invitation->team->name,
                    'slug' => $invitation->team->slug,
                ],
            ]);

        $gamesQuery = Game::query()->forWorkspace($workspace->id);

        $gameCountsByStatus = (clone $gamesQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $liveCount = (int) ($gameCountsByStatus[GameStatus::Live->value] ?? 0);
        $pausedCount = (int) ($gameCountsByStatus[GameStatus::Paused->value] ?? 0);
        $readyCount = (int) ($gameCountsByStatus[GameStatus::Ready->value] ?? 0);
        $draftCount = (int) ($gameCountsByStatus[GameStatus::Draft->value] ?? 0);
        $finishedCount = (int) ($gameCountsByStatus[GameStatus::Finished->value] ?? 0);
        $totalGames = (int) $gameCountsByStatus->sum();

        $activeGames = (clone $gamesQuery)
            ->whereIn('status', [GameStatus::Live->value, GameStatus::Paused->value])
            ->with(['gameTeams', 'tournament'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [GameStatus::Live->value])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (Game $game): array => $this->formatGameSummary($game));

        $recentGames = (clone $gamesQuery)
            ->with(['gameTeams', 'tournament'])
            ->orderByRaw('COALESCE(finished_at, started_at, scheduled_at, created_at) DESC')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (Game $game): array => $this->formatGameSummary($game));

        $teamsCount = BasketballTeam::query()->forWorkspace($workspace->id)->regular()->count();
        $playersCount = Player::query()
            ->whereHas('basketballTeam', fn ($query) => $query->forWorkspace($workspace->id))
            ->count();
        $officialsCount = Official::query()->forWorkspace($workspace->id)->count();

        $tournamentsQuery = Tournament::query()->forWorkspace($workspace->id);

        $tournamentCountsByStatus = (clone $tournamentsQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $recentTournaments = (clone $tournamentsQuery)
            ->withCount(['tournamentBasketballTeams', 'games'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [TournamentStatus::Ongoing->value])
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->limit(4)
            ->get()
            ->map(fn (Tournament $tournament): array => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'status' => $tournament->status->value,
                'startDate' => $tournament->start_date?->toDateString(),
                'endDate' => $tournament->end_date?->toDateString(),
                'venue' => $tournament->venue,
                'teamsCount' => (int) $tournament->tournament_basketball_teams_count,
                'gamesCount' => (int) $tournament->games_count,
            ]);

        return Inertia::render('Dashboard', [
            'pendingInvitations' => $pendingInvitations,
            'summary' => [
                'games' => [
                    'total' => $totalGames,
                    'live' => $liveCount,
                    'paused' => $pausedCount,
                    'ready' => $readyCount,
                    'draft' => $draftCount,
                    'finished' => $finishedCount,
                ],
                'teamsCount' => $teamsCount,
                'playersCount' => $playersCount,
                'officialsCount' => $officialsCount,
                'tournaments' => [
                    'total' => (int) $tournamentCountsByStatus->sum(),
                    'ongoing' => (int) ($tournamentCountsByStatus[TournamentStatus::Ongoing->value] ?? 0),
                    'draft' => (int) ($tournamentCountsByStatus[TournamentStatus::Draft->value] ?? 0),
                    'completed' => (int) ($tournamentCountsByStatus[TournamentStatus::Completed->value] ?? 0),
                ],
            ],
            'activeGames' => $activeGames,
            'recentGames' => $recentGames,
            'recentTournaments' => $recentTournaments,
        ]);
    }

    /**
     * Format a Game model into a concise dashboard summary payload.
     *
     * @return array<string, mixed>
     */
    private function formatGameSummary(Game $game): array
    {
        $teamA = $game->gameTeams->firstWhere('side', 'A');
        $teamB = $game->gameTeams->firstWhere('side', 'B');

        return [
            'id' => $game->id,
            'gameNumber' => $game->game_number,
            'competitionName' => $game->competition_name ?? $game->tournament?->name,
            'venue' => $game->venue,
            'court' => $game->court,
            'status' => $game->status->value,
            'gameMode' => $game->game_mode->value,
            'currentPeriodNumber' => $game->current_period_number,
            'clockRemainingSeconds' => $game->clock_remaining_seconds,
            'clockRunning' => $game->clock_running,
            'targetScore' => $game->target_score,
            'isOvertime' => $game->is_overtime,
            'scheduledAt' => $game->scheduled_at?->toIso8601String(),
            'startedAt' => $game->started_at?->toIso8601String(),
            'finishedAt' => $game->finished_at?->toIso8601String(),
            'teamA' => $teamA ? [
                'id' => $teamA->id,
                'name' => $teamA->team_name_snapshot,
                'shortName' => $teamA->short_name_snapshot,
                'color' => $teamA->team_color_snapshot,
                'score' => $teamA->final_score,
            ] : null,
            'teamB' => $teamB ? [
                'id' => $teamB->id,
                'name' => $teamB->team_name_snapshot,
                'shortName' => $teamB->short_name_snapshot,
                'color' => $teamB->team_color_snapshot,
                'score' => $teamB->final_score,
            ] : null,
        ];
    }
}
