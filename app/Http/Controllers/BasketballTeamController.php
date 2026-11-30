<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\BasketballTeam;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BasketballTeamController extends Controller
{
    use ResolvesWorkspace;

    /**
     * Display the active workspace's regular basketball teams.
     */
    public function index(Request $request, string $currentTeam): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $search = trim((string) $request->query('search', ''));

        $teams = BasketballTeam::query()
            ->forWorkspace($workspace->id)
            ->regular()
            ->withCount('players')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($subQuery) use ($search): void {
                    $subQuery->where('name', 'ilike', "%{$search}%")
                        ->orWhere('short_name', 'ilike', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->get()
            ->map(fn (BasketballTeam $team): array => [
                'id' => $team->id,
                'name' => $team->name,
                'shortName' => $team->short_name,
                'primaryColor' => $team->primary_color ?? '#1E40AF',
                'secondaryColor' => $team->secondary_color,
                'logo' => $team->logo,
                'playersCount' => (int) $team->players_count,
                'createdAt' => $team->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return Inertia::render('basketball-teams/Index', [
            'teams' => $teams,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Store a newly created basketball team.
     */
    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $validated = $this->validateTeam($request);

        BasketballTeam::create([
            'team_id' => $workspace->id,
            'user_id' => $request->user()->id,
            'name' => $validated['name'],
            'short_name' => $validated['short_name'] ?? null,
            'primary_color' => $validated['primary_color'],
            'secondary_color' => $validated['secondary_color'] ?? null,
            'logo' => $validated['logo'] ?? null,
            'is_regular_team' => true,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Regular basketball team created.'),
        ]);

        return back();
    }

    /**
     * Update an existing basketball team.
     */
    public function update(Request $request, string $currentTeam, BasketballTeam $basketballTeam): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($basketballTeam, $workspace);
        Gate::authorize('update', $basketballTeam);

        $validated = $this->validateTeam($request);

        $basketballTeam->update([
            'name' => $validated['name'],
            'short_name' => $validated['short_name'] ?? null,
            'primary_color' => $validated['primary_color'],
            'secondary_color' => $validated['secondary_color'] ?? null,
            'logo' => $validated['logo'] ?? null,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Basketball team updated.'),
        ]);

        return back();
    }

    /**
     * Soft-delete a basketball team while preserving historical game snapshots.
     */
    public function destroy(string $currentTeam, BasketballTeam $basketballTeam): RedirectResponse
    {
        $workspace = $this->resolveWorkspace($currentTeam);
        $this->ensureInWorkspace($basketballTeam, $workspace);
        Gate::authorize('delete', $basketballTeam);

        $basketballTeam->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Basketball team deleted. Historical match snapshots remain preserved.'),
        ]);

        return back();
    }

    /**
     * Validate basketball team payload.
     *
     * @return array<string, mixed>
     */
    private function validateTeam(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'short_name' => ['nullable', 'string', 'max:5'],
            'primary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
