<?php

use App\Enums\GameStatus;
use App\Enums\TeamRole;
use App\Enums\TournamentStatus;
use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\GameTeam;
use App\Models\Official;
use App\Models\Player;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\Tournament;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $response = $this
        ->actingAs($user)
        ->get(route('dashboard', ['current_team' => $user->currentTeam->slug]));

    $response->assertOk();
});

test('dashboard includes pending invitations for the authenticated user', function () {
    $owner = User::factory()->create(['name' => 'Taylor Otwell']);
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create(['name' => 'Laravel Team']);

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->has('pendingInvitations', 1)
        ->where('pendingInvitations.0.code', $invitation->code)
        ->where('pendingInvitations.0.inviterName', 'Taylor Otwell')
        ->where('pendingInvitations.0.team.name', 'Laravel Team')
        ->where('pendingInvitations.0.team.slug', $team->slug)
        ->missing('pendingInvitations.0.teamName'),
    );
});

test('dashboard does not include accepted invitations', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    TeamInvitation::factory()->accepted()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->has('pendingInvitations', 0),
    );
});

test('dashboard excludes expired invitations without deleting them', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->expired()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->has('pendingInvitations', 0),
    );

    $this->assertDatabaseHas('team_invitations', [
        'id' => $invitation->id,
    ]);
});

test('dashboard does not include or delete other users invitations', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->expired()->create([
        'team_id' => $team->id,
        'email' => 'someone@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->has('pendingInvitations', 0),
    );

    $this->assertDatabaseHas('team_invitations', [
        'id' => $invitation->id,
    ]);
});

test('dashboard displays database summaries and recent items scoped to user ownership', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $teamA = BasketballTeam::factory()->for($user)->create(['name' => 'My Team A']);
    $teamB = BasketballTeam::factory()->for($user)->create(['name' => 'My Team B']);
    Player::factory()->count(3)->for($teamA)->create();
    Official::factory()->count(2)->for($user)->create();

    $tournament = Tournament::factory()->for($user, 'creator')->create([
        'name' => 'My 3x3 Cup',
        'status' => TournamentStatus::Ongoing,
    ]);

    $liveGame = Game::factory()->live()->create([
        'created_by' => $user->id,
        'competition_name' => 'My Live Match',
        'started_at' => now(),
    ]);
    GameTeam::factory()->for($liveGame)->sideA()->create(['team_name_snapshot' => 'Alpha', 'final_score' => 14]);
    GameTeam::factory()->for($liveGame)->sideB()->create(['team_name_snapshot' => 'Beta', 'final_score' => 12]);

    $finishedGame = Game::factory()->finished()->create([
        'created_by' => $user->id,
        'competition_name' => 'My Finished Match',
        'finished_at' => now()->subHour(),
    ]);
    GameTeam::factory()->for($finishedGame)->sideA()->create(['team_name_snapshot' => 'Gamma', 'final_score' => 21]);
    GameTeam::factory()->for($finishedGame)->sideB()->create(['team_name_snapshot' => 'Delta', 'final_score' => 18]);

    // Other user's data that must NOT leak into $user's dashboard
    $otherTeam = BasketballTeam::factory()->for($otherUser)->create();
    Player::factory()->count(4)->for($otherTeam)->create();
    Official::factory()->for($otherUser)->create();
    Tournament::factory()->for($otherUser, 'creator')->create(['status' => TournamentStatus::Ongoing]);
    Game::factory()->live()->create(['created_by' => $otherUser->id, 'competition_name' => 'Other User Live']);

    $response = $this
        ->actingAs($user)
        ->get(route('dashboard', ['current_team' => $user->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->where('summary.games.total', 2)
        ->where('summary.games.live', 1)
        ->where('summary.games.finished', 1)
        ->where('summary.teamsCount', 2)
        ->where('summary.playersCount', 3)
        ->where('summary.officialsCount', 2)
        ->where('summary.tournaments.total', 1)
        ->where('summary.tournaments.ongoing', 1)
        ->has('activeGames', 1)
        ->where('activeGames.0.competitionName', 'My Live Match')
        ->where('activeGames.0.status', GameStatus::Live->value)
        ->where('activeGames.0.teamA.score', 14)
        ->where('activeGames.0.teamB.score', 12)
        ->has('recentGames', 2)
        ->has('recentTournaments', 1)
        ->where('recentTournaments.0.name', 'My 3x3 Cup'),
    );
});

test('all primary navigation routes render cleanly with user-scoped counts', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $team = BasketballTeam::factory()->for($user)->create();
    Player::factory()->for($team)->create();
    Official::factory()->for($user)->create();
    Tournament::factory()->for($user, 'creator')->create();
    Game::factory()->create(['created_by' => $user->id]);

    // Other user's records
    Game::factory()->create(['created_by' => $otherUser->id]);

    $routes = [
        ['name' => 'games.index', 'component' => 'games/Index', 'prop' => 'games', 'count' => 1],
        ['name' => 'basketball-teams.index', 'component' => 'basketball-teams/Index', 'prop' => 'teams', 'count' => 1],
        ['name' => 'players.index', 'component' => 'players/Index', 'prop' => 'players', 'count' => 1],
        ['name' => 'tournaments.index', 'component' => 'tournaments/Index', 'prop' => 'tournaments', 'count' => 1],
    ];

    foreach ($routes as $item) {
        $this->actingAs($user)
            ->get(route($item['name'], ['current_team' => $user->currentTeam->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component($item['component'])
                ->has($item['prop'], $item['count']),
            );
    }

    $this->actingAs($user)
        ->get(route('officials.index', ['current_team' => $user->currentTeam->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('SectionOverview')
            ->where('section', 'officials')
            ->where('count', 1),
        );
});
