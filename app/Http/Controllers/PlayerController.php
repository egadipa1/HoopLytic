<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\BasketballTeam;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlayerController extends Controller
{
    use ResolvesWorkspace;

    /**
     * Display master players belonging to the active workspace's basketball teams.
     */
    public function index(Request $request, string $currentTeam): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $search = trim((string) $request->query('search', ''));
        $teamFilter = $request->query('basketball_team_id');
        $teamFilterId = $teamFilter !== null && $teamFilter !== '' ? (int) $teamFilter : null;

        $teams = BasketballTeam::query()
            ->forWorkspace($workspace->id)
            ->orderBy('name')
            ->get(['id', 'name', 'short_name', 'primary_color'])
            ->map(fn (BasketballTeam $team): array => [
                'id' => $team->id,
                'name' => $team->name,
                'shortName' => $team->short_name,
                'primaryColor' => $team->primary_color ?? '#1E40AF',
            ])
            ->values()
            ->all();

        $players = Player::query()
            ->with('basketballTeam:id,name,short_name,primary_color')
            ->whereHas('basketballTeam', fn ($query) => $query->forWorkspace($workspace->id))
            ->when($teamFilterId !== null, fn ($query) => $query->where('basketball_team_id', $teamFilterId))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($subQuery) use ($search): void {
                    $subQuery->where('name', 'ilike', "%{$search}%")
                        ->orWhere('jersey_number', 'ilike', "%{$search}%")
                        ->orWhere('position', 'ilike', "%{$search}%");
                });
            })
            ->orderBy('basketball_team_id')
            ->orderBy('jersey_number')
            ->orderBy('name')
            ->get()
            ->map(fn (Player $player): array => [
                'id' => $player->id,
                'basketballTeamId' => $player->basketball_team_id,
                'teamName' => $player->basketballTeam?->name ?? '',
                'teamShortName' => $player->basketballTeam?->short_name,
                'teamColor' => $player->basketballTeam?->primary_color ?? '#1E40AF',
                'name' => $player->name,
                'jerseyNumber' => $player->jersey_number,
                'position' => $player->position,
                'isCaptain' => $player->is_captain,
                'photo' => $player->photo,
            ])
            ->values()
            ->all();

        return Inertia::render('players/Index', [
            'players' => $players,
            'teams' => $teams,
            'filters' => [
                'search' => $search,
                'basketball_team_id' => $teamFilterId,
            ],
        ]);
    }

    /**
     * Store a newly created master player attached to one owned basketball team.
     */
    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $team = $this->resolveOwnedTeam($request, $workspace);
        $validated = $this->validatePlayer($request, $team->id);

        Player::create([
            'basketball_team_id' => $team->id,
            'name' => $validated['name'],
            'jersey_number' => $validated['jersey_number'],
            'position' => $validated['position'] ?? null,
            'is_captain' => (bool) ($validated['is_captain'] ?? false),
            'photo' => $validated['photo'] ?? null,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Player added.'),
        ]);

        return back();
    }

    /**
     * Update an existing master player.
     */
    public function update(Request $request, string $currentTeam, Player $player): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $player->loadMissing('basketballTeam');
        abort_if($player->basketballTeam?->team_id !== $workspace->id, 403);
        Gate::authorize('update', $player);

        $team = $this->resolveOwnedTeam($request, $workspace);
        $validated = $this->validatePlayer($request, $team->id, $player);

        $player->update([
            'basketball_team_id' => $team->id,
            'name' => $validated['name'],
            'jersey_number' => $validated['jersey_number'],
            'position' => $validated['position'] ?? null,
            'is_captain' => (bool) ($validated['is_captain'] ?? false),
            'photo' => $validated['photo'] ?? null,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Player updated.'),
        ]);

        return back();
    }

    /**
     * Soft-delete a master player while preserving historical game snapshots.
     */
    public function destroy(string $currentTeam, Player $player): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $player->loadMissing('basketballTeam');
        abort_if($player->basketballTeam?->team_id !== $workspace->id, 403);
        Gate::authorize('delete', $player);

        $player->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Player deleted. Historical match snapshots remain preserved.'),
        ]);

        return back();
    }

    /**
     * Ensure the selected basketball team exists and belongs to the active workspace.
     */
    private function resolveOwnedTeam(Request $request, Team $workspace): BasketballTeam
    {
        $teamId = (int) $request->input('basketball_team_id');

        if ($teamId <= 0) {
            throw ValidationException::withMessages([
                'basketball_team_id' => 'A basketball team is required.',
            ]);
        }

        $team = BasketballTeam::query()->find($teamId);

        if ($team === null) {
            throw ValidationException::withMessages([
                'basketball_team_id' => 'The selected basketball team does not exist.',
            ]);
        }

        if ($team->team_id !== $workspace->id || ! $request->user()->belongsToTeam($workspace)) {
            abort(403, 'You are not authorized to add players to this team.');
        }

        return $team;
    }

    /**
     * Validate player fields including unique active jersey number per team.
     *
     * @return array<string, mixed>
     */
    private function validatePlayer(Request $request, int $teamId, ?Player $player = null): array
    {
        return $request->validate([
            'basketball_team_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'jersey_number' => [
                'required',
                'string',
                'max:4',
                Rule::unique('players', 'jersey_number')
                    ->where(fn ($query) => $query
                        ->where('basketball_team_id', $teamId)
                        ->whereNull('deleted_at'))
                    ->ignore($player?->id),
            ],
            'position' => ['nullable', 'string', 'max:50'],
            'is_captain' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
