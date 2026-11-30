<?php

use App\Enums\GameMode;
use App\Enums\GameStatus;
use App\Enums\TeamRole;
use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\GameTeam;
use App\Models\Player;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('user can switch active workspace with membership validation and dashboard reflects active workspace', function () {
    $user = User::factory()->create();
    $workspaceA = $user->currentTeam;
    $workspaceA->update(['name' => 'Workspace Alpha']);

    $workspaceB = Team::factory()->create(['name' => 'Workspace Beta']);
    $workspaceB->members()->attach($user, ['role' => TeamRole::Owner->value]);

    $outsiderWorkspace = Team::factory()->create(['name' => 'Outsider Workspace']);

    // Populate Workspace A data
    $teamA = BasketballTeam::factory()->for($user)->create(['team_id' => $workspaceA->id, 'name' => 'Alpha Hoops', 'is_regular_team' => true]);
    Tournament::factory()->for($user, 'creator')->create(['team_id' => $workspaceA->id, 'name' => 'Alpha Cup']);
    Game::factory()->create(['team_id' => $workspaceA->id, 'created_by' => $user->id, 'competition_name' => 'Alpha Match']);

    // Populate Workspace B data
    $teamB1 = BasketballTeam::factory()->for($user)->create(['team_id' => $workspaceB->id, 'name' => 'Beta Sharks', 'is_regular_team' => true]);
    $teamB2 = BasketballTeam::factory()->for($user)->create(['team_id' => $workspaceB->id, 'name' => 'Beta Knights', 'is_regular_team' => true]);
    Tournament::factory()->count(2)->for($user, 'creator')->create(['team_id' => $workspaceB->id]);

    // Cannot switch to a workspace where user is not a member
    $this->actingAs($user)
        ->post(route('teams.switch', ['team' => $outsiderWorkspace->slug]))
        ->assertForbidden();

    // Dashboard for Workspace A shows only Workspace A counts
    $this->actingAs($user)
        ->get(route('dashboard', ['current_team' => $workspaceA->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentTeam.name', 'Workspace Alpha')
            ->where('summary.teamsCount', 1)
            ->where('summary.tournaments.total', 1)
            ->where('summary.games.total', 1)
            ->has('teams', 2),
        );

    // Switch to Workspace B
    $this->actingAs($user)
        ->post(route('teams.switch', ['team' => $workspaceB->slug]))
        ->assertRedirect();

    expect($user->fresh()->current_team_id)->toBe($workspaceB->id);

    // Dashboard for Workspace B shows only Workspace B counts
    $this->actingAs($user->fresh())
        ->get(route('dashboard', ['current_team' => $workspaceB->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentTeam.name', 'Workspace Beta')
            ->where('summary.teamsCount', 2)
            ->where('summary.tournaments.total', 2)
            ->where('summary.games.total', 0),
        );
});

test('workspace members share access within workspace while cross-workspace ID manipulation and unauthorized deletes are blocked', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();

    $sharedWorkspace = Team::factory()->create(['name' => 'DBC Event']);
    $sharedWorkspace->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $sharedWorkspace->members()->attach($member, ['role' => TeamRole::Member->value]);

    $otherWorkspace = $owner->currentTeam;

    $tournament = Tournament::factory()->for($owner, 'creator')->create([
        'team_id' => $sharedWorkspace->id,
        'name' => 'DBC 2026',
    ]);
    $game = Game::factory()->ready()->create([
        'team_id' => $sharedWorkspace->id,
        'created_by' => $owner->id,
        'competition_name' => 'DBC Opening',
    ]);
    $otherTournament = Tournament::factory()->for($owner, 'creator')->create([
        'team_id' => $otherWorkspace->id,
        'name' => 'Other Workspace Cup',
    ]);

    // Member of sharedWorkspace can view Tournament and Game in sharedWorkspace
    $this->actingAs($member)
        ->get(route('tournaments.show', ['current_team' => $sharedWorkspace->slug, 'tournament' => $tournament->id]))
        ->assertOk();

    $this->actingAs($member)
        ->get(route('games.show', ['current_team' => $sharedWorkspace->slug, 'game' => $game->id]))
        ->assertOk();

    // Member CANNOT delete administrative tournament created by owner
    $this->actingAs($member)
        ->delete(route('tournaments.destroy', ['current_team' => $sharedWorkspace->slug, 'tournament' => $tournament->id]))
        ->assertForbidden();

    // Outsider CANNOT view or modify sharedWorkspace resources
    $this->actingAs($outsider)
        ->get(route('tournaments.show', ['current_team' => $sharedWorkspace->slug, 'tournament' => $tournament->id]))
        ->assertForbidden();

    // Even owner CANNOT access otherWorkspace's tournament via sharedWorkspace URL
    $this->actingAs($owner)
        ->get(route('tournaments.show', ['current_team' => $sharedWorkspace->slug, 'tournament' => $otherTournament->id]))
        ->assertForbidden();
});

test('tournament teams are isolated from regular teams until explicitly saved for regular games and snapshots remain immutable', function () {
    $user = User::factory()->create();
    $workspace = $user->currentTeam;

    $tournamentA = Tournament::factory()->for($user, 'creator')->create(['team_id' => $workspace->id, 'name' => 'Cup A']);
    $tournamentB = Tournament::factory()->for($user, 'creator')->create(['team_id' => $workspace->id, 'name' => 'Cup B']);

    // Create a tournament-only team inside Tournament A
    $this->actingAs($user)
        ->post(route('tournaments.teams.store', ['current_team' => $workspace->slug, 'tournament' => $tournamentA->id]), [
            'name' => 'Cup A Exclusives',
            'short_name' => 'CAE',
            'primary_color' => '#1E40AF',
        ])
        ->assertRedirect();

    $tournamentOnlyTeam = BasketballTeam::query()->where('name', 'Cup A Exclusives')->firstOrFail();
    expect($tournamentOnlyTeam->team_id)->toBe($workspace->id)
        ->and($tournamentOnlyTeam->is_regular_team)->toBeFalse();

    // Add player to tournament-only team
    $this->actingAs($user)
        ->post(route('tournaments.teams.players.store', [
            'current_team' => $workspace->slug,
            'tournament' => $tournamentA->id,
            'basketballTeam' => $tournamentOnlyTeam->id,
        ]), [
            'name' => 'Cup Player 1',
            'jersey_number' => '7',
        ])
        ->assertRedirect();

    $cupPlayer = Player::query()->where('basketball_team_id', $tournamentOnlyTeam->id)->firstOrFail();

    // Tournament-only team does NOT appear on Regular Teams page
    $this->actingAs($user)
        ->get(route('basketball-teams.index', ['current_team' => $workspace->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('teams', 0));

    // Tournament-only team does NOT appear in Tournament B participants
    $this->actingAs($user)
        ->get(route('tournaments.show', ['current_team' => $workspace->slug, 'tournament' => $tournamentB->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('participants', 0));

    // Tournament-only team does NOT appear in Regular Game options and is rejected by CreateGameSetup
    $this->actingAs($user)
        ->get(route('games.create', ['current_team' => $workspace->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('masterTeams', 0));

    $this->actingAs($user)
        ->post(route('games.store', ['current_team' => $workspace->slug]), [
            'game_mode' => GameMode::Regular->value,
            'status' => GameStatus::Ready->value,
            'teams' => [
                'A' => [
                    'basketball_team_id' => $tournamentOnlyTeam->id,
                    'team_name_snapshot' => 'Cup A Exclusives',
                    'team_color_snapshot' => '#1E40AF',
                    'players' => [
                        ['player_id' => $cupPlayer->id, 'player_name_snapshot' => 'Cup Player 1', 'jersey_number_snapshot' => '7'],
                    ],
                ],
                'B' => [
                    'basketball_team_id' => null,
                    'team_name_snapshot' => 'Temp Squad',
                    'team_color_snapshot' => '#DC2626',
                    'players' => [
                        ['player_id' => null, 'player_name_snapshot' => 'Temp Player', 'jersey_number_snapshot' => '9'],
                    ],
                ],
            ],
        ])
        ->assertSessionHasErrors('teams.A.basketball_team_id');

    // Explicitly save Tournament A team for Regular Games (no duplication)
    $this->actingAs($user)
        ->post(route('tournaments.teams.save-regular', [
            'current_team' => $workspace->slug,
            'tournament' => $tournamentA->id,
            'basketballTeam' => $tournamentOnlyTeam->id,
        ]))
        ->assertRedirect();

    expect(BasketballTeam::query()->where('team_id', $workspace->id)->count())->toBe(1)
        ->and($tournamentOnlyTeam->fresh()->is_regular_team)->toBeTrue();

    // Now it appears on Regular Teams and can be used in a Regular Game with a Temporary Team
    $this->actingAs($user)
        ->post(route('games.store', ['current_team' => $workspace->slug]), [
            'game_mode' => GameMode::Regular->value,
            'status' => GameStatus::Ready->value,
            'competition_name' => 'Regular Snapshot Check',
            'teams' => [
                'A' => [
                    'basketball_team_id' => $tournamentOnlyTeam->id,
                    'team_name_snapshot' => 'Cup A Exclusives',
                    'team_color_snapshot' => '#1E40AF',
                    'players' => [
                        ['player_id' => $cupPlayer->id, 'player_name_snapshot' => 'Cup Player 1', 'jersey_number_snapshot' => '7'],
                    ],
                ],
                'B' => [
                    'basketball_team_id' => null,
                    'team_name_snapshot' => 'Temp Squad',
                    'team_color_snapshot' => '#DC2626',
                    'players' => [
                        ['player_id' => null, 'player_name_snapshot' => 'Temp Player', 'jersey_number_snapshot' => '9'],
                    ],
                ],
            ],
        ])
        ->assertRedirect();

    $game = Game::query()->where('competition_name', 'Regular Snapshot Check')->firstOrFail();

    // Edit master team name -> existing GameTeam snapshot remains unchanged
    $this->actingAs($user)
        ->patch(route('tournaments.teams.update', [
            'current_team' => $workspace->slug,
            'tournament' => $tournamentA->id,
            'basketballTeam' => $tournamentOnlyTeam->id,
        ]), [
            'name' => 'Cup A Renamed',
            'short_name' => 'CAR',
            'primary_color' => '#000000',
        ])
        ->assertRedirect();

    $snapshot = GameTeam::query()->where('game_id', $game->id)->where('side', 'A')->firstOrFail();
    expect($snapshot->team_name_snapshot)->toBe('Cup A Exclusives')
        ->and($tournamentOnlyTeam->fresh()->name)->toBe('Cup A Renamed');
});
