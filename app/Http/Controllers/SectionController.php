<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\Official;
use App\Models\Player;
use App\Models\Tournament;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SectionController extends Controller
{
    use ResolvesWorkspace;

    public function games(Request $request, string $currentTeam): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);

        return $this->renderSection(
            section: 'games',
            title: 'Games',
            description: 'Manage 3x3 matches, schedules, live scoring sessions, and match reports.',
            count: Game::query()->forWorkspace($workspace->id)->count(),
            itemLabel: 'games',
        );
    }

    public function basketballTeams(Request $request, string $currentTeam): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);

        return $this->renderSection(
            section: 'teams',
            title: 'Teams',
            description: 'Manage registered 3x3 basketball teams, colors, and team rosters.',
            count: BasketballTeam::query()->forWorkspace($workspace->id)->regular()->count(),
            itemLabel: 'teams',
        );
    }

    public function players(Request $request, string $currentTeam): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);

        return $this->renderSection(
            section: 'players',
            title: 'Players',
            description: 'Browse and manage player profiles, jersey numbers, and positions.',
            count: Player::query()
                ->whereHas('basketballTeam', fn ($query) => $query->forWorkspace($workspace->id))
                ->count(),
            itemLabel: 'players',
        );
    }

    public function tournaments(Request $request, string $currentTeam): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);

        return $this->renderSection(
            section: 'tournaments',
            title: 'Tournaments',
            description: 'Organize 3x3 tournaments, participating teams, and tournament schedules.',
            count: Tournament::query()->forWorkspace($workspace->id)->count(),
            itemLabel: 'tournaments',
        );
    }

    public function officials(Request $request, string $currentTeam): Response
    {
        $workspace = $this->resolveWorkspace($currentTeam);

        return $this->renderSection(
            section: 'officials',
            title: 'Officials',
            description: 'Manage referees, crew chiefs, umpires, and game commissioners.',
            count: Official::query()->forWorkspace($workspace->id)->count(),
            itemLabel: 'officials',
        );
    }

    private function renderSection(
        string $section,
        string $title,
        string $description,
        int $count,
        string $itemLabel,
    ): Response {
        return Inertia::render('SectionOverview', [
            'section' => $section,
            'title' => $title,
            'description' => $description,
            'count' => $count,
            'itemLabel' => $itemLabel,
        ]);
    }
}
