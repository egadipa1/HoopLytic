<?php

use App\Enums\GameMode;
use App\Enums\GameStatus;
use App\Enums\TournamentStatus;
use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentBasketballTeam;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('user can create, update, and soft-delete basketball teams while preserving game snapshots', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $slug = $user->currentTeam->slug;

    // Render Teams page
    $this->actingAs($user)
        ->get(route('basketball-teams.index', ['current_team' => $slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('basketball-teams/Index'));

    // Validation: short_name max 5
    $this->actingAs($user)
        ->post(route('basketball-teams.store', ['current_team' => $slug]), [
            'name' => 'Jakarta Hoops',
            'short_name' => 'TOOLONG',
            'primary_color' => '#2563eb',
        ])
        ->assertSessionHasErrors('short_name');

    // Create team
    $this->actingAs($user)
        ->post(route('basketball-teams.store', ['current_team' => $slug]), [
            'name' => 'Jakarta Hoops',
            'short_name' => 'JKT',
            'primary_color' => '#2563eb',
            'secondary_color' => '#ffffff',
        ])
        ->assertRedirect();

    $team = BasketballTeam::query()->where('user_id', $user->id)->firstOrFail();
    expect($team->name)->toBe('Jakarta Hoops');

    // Ownership check on update
    $this->actingAs($otherUser)
        ->patch(route('basketball-teams.update', [
            'current_team' => $otherUser->currentTeam->slug,
            'basketballTeam' => $team->id,
        ]), [
            'name' => 'Hacked',
            'primary_color' => '#000000',
        ])
        ->assertForbidden();

    // Update team
    $this->actingAs($user)
        ->patch(route('basketball-teams.update', [
            'current_team' => $slug,
            'basketballTeam' => $team->id,
        ]), [
            'name' => 'Jakarta Hoops Pro',
            'short_name' => 'JKTP',
            'primary_color' => '#1d4ed8',
        ])
        ->assertRedirect();

    expect($team->fresh()->name)->toBe('Jakarta Hoops Pro');

    // Create a historical game snapshot referencing this team
    $game = Game::factory()->finished()->create(['created_by' => $user->id]);
    $snapshot = GameTeam::factory()->for($game)->sideA()->create([
        'basketball_team_id' => $team->id,
        'team_name_snapshot' => 'Jakarta Hoops Pro',
    ]);

    // Delete team (soft-delete) preserves snapshot
    $this->actingAs($user)
        ->delete(route('basketball-teams.destroy', [
            'current_team' => $slug,
            'basketballTeam' => $team->id,
        ]))
        ->assertRedirect();

    expect(BasketballTeam::find($team->id))->toBeNull()
        ->and($snapshot->fresh()->team_name_snapshot)->toBe('Jakarta Hoops Pro');
});

test('user can create, update, and delete players attached to owned basketball teams', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $slug = $user->currentTeam->slug;

    $team = BasketballTeam::factory()->for($user)->create(['name' => 'Alpha']);
    $otherTeam = BasketballTeam::factory()->for($otherUser)->create(['name' => 'Enemy']);

    $this->actingAs($user)
        ->get(route('players.index', ['current_team' => $slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('players/Index'));

    // Cannot create player without team
    $this->actingAs($user)
        ->post(route('players.store', ['current_team' => $slug]), [
            'name' => 'No Team Player',
            'jersey_number' => '7',
        ])
        ->assertSessionHasErrors('basketball_team_id');

    // Cannot create player on another user's team
    $this->actingAs($user)
        ->post(route('players.store', ['current_team' => $slug]), [
            'basketball_team_id' => $otherTeam->id,
            'name' => 'Unauthorized Player',
            'jersey_number' => '7',
        ])
        ->assertForbidden();

    // Create player
    $this->actingAs($user)
        ->post(route('players.store', ['current_team' => $slug]), [
            'basketball_team_id' => $team->id,
            'name' => 'Andi',
            'jersey_number' => '7',
            'position' => 'Guard',
            'is_captain' => true,
        ])
        ->assertRedirect();

    $player = Player::query()->where('basketball_team_id', $team->id)->firstOrFail();

    // Duplicate jersey number on same team fails
    $this->actingAs($user)
        ->post(route('players.store', ['current_team' => $slug]), [
            'basketball_team_id' => $team->id,
            'name' => 'Budi',
            'jersey_number' => '7',
        ])
        ->assertSessionHasErrors('jersey_number');

    // Update player
    $this->actingAs($user)
        ->patch(route('players.update', ['current_team' => $slug, 'player' => $player->id]), [
            'basketball_team_id' => $team->id,
            'name' => 'Andi Updated',
            'jersey_number' => '10',
            'is_captain' => false,
        ])
        ->assertRedirect();

    expect($player->fresh()->name)->toBe('Andi Updated')
        ->and($player->fresh()->jersey_number)->toBe('10');

    // Snapshot preservation on delete
    $game = Game::factory()->finished()->create(['created_by' => $user->id]);
    $gameTeam = GameTeam::factory()->for($game)->sideA()->create(['basketball_team_id' => $team->id]);
    $gamePlayer = GamePlayer::factory()->for($gameTeam)->create([
        'player_id' => $player->id,
        'player_name_snapshot' => 'Andi Updated',
    ]);

    $this->actingAs($user)
        ->delete(route('players.destroy', ['current_team' => $slug, 'player' => $player->id]))
        ->assertRedirect();

    expect(Player::find($player->id))->toBeNull()
        ->and($gamePlayer->fresh()->player_name_snapshot)->toBe('Andi Updated');
});

test('user can manage tournaments and tournament participants', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $slug = $user->currentTeam->slug;

    $teamA = BasketballTeam::factory()->for($user)->create(['name' => 'Team A']);
    $teamB = BasketballTeam::factory()->for($user)->create(['name' => 'Team B']);
    $otherTeam = BasketballTeam::factory()->for($otherUser)->create();

    $this->actingAs($user)
        ->get(route('tournaments.index', ['current_team' => $slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('tournaments/Index'));

    // Create tournament
    $this->actingAs($user)
        ->post(route('tournaments.store', ['current_team' => $slug]), [
            'name' => 'HoopLytic 3x3 Open',
            'status' => TournamentStatus::Ongoing->value,
            'city' => 'Jakarta',
        ])
        ->assertRedirect();

    $tournament = Tournament::query()->where('created_by', $user->id)->firstOrFail();

    // Add participants
    $this->actingAs($user)
        ->post(route('tournaments.participants.store', ['current_team' => $slug, 'tournament' => $tournament->id]), [
            'basketball_team_id' => $teamA->id,
        ])
        ->assertRedirect();

    $this->actingAs($user)
        ->post(route('tournaments.participants.store', ['current_team' => $slug, 'tournament' => $tournament->id]), [
            'basketball_team_id' => $teamB->id,
        ])
        ->assertRedirect();

    // Cannot add another user's team
    $this->actingAs($user)
        ->post(route('tournaments.participants.store', ['current_team' => $slug, 'tournament' => $tournament->id]), [
            'basketball_team_id' => $otherTeam->id,
        ])
        ->assertForbidden();

    // View tournament details
    $this->actingAs($user)
        ->get(route('tournaments.show', ['current_team' => $slug, 'tournament' => $tournament->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tournaments/Show')
            ->has('participants', 2),
        );

    // Remove participant
    $this->actingAs($user)
        ->delete(route('tournaments.participants.destroy', [
            'current_team' => $slug,
            'tournament' => $tournament->id,
            'basketballTeam' => $teamB->id,
        ]))
        ->assertRedirect();

    expect($tournament->tournamentBasketballTeams()->count())->toBe(1);
});

test('user can create and update regular and tournament games and cannot edit started games', function () {
    $user = User::factory()->create();
    $slug = $user->currentTeam->slug;

    $teamA = BasketballTeam::factory()->for($user)->create(['name' => 'Saved A', 'short_name' => 'SVA']);
    $playerA = Player::factory()->for($teamA)->create(['name' => 'Player A1', 'jersey_number' => '1']);

    $teamB = BasketballTeam::factory()->for($user)->create(['name' => 'Saved B', 'short_name' => 'SVB']);
    $playerB = Player::factory()->for($teamB)->create(['name' => 'Player B1', 'jersey_number' => '2']);

    $tournament = Tournament::factory()->for($user, 'creator')->create(['name' => 'Cup 2026']);
    TournamentBasketballTeam::factory()->for($tournament)->for($teamA)->create(['status' => 'ACTIVE']);
    TournamentBasketballTeam::factory()->for($tournament)->for($teamB)->create(['status' => 'ACTIVE']);

    // Render Games index and create form
    $this->actingAs($user)
        ->get(route('games.index', ['current_team' => $slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('games/Index'));

    $this->actingAs($user)
        ->get(route('games.create', ['current_team' => $slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('games/Form'));

    // Create Regular Game (Side A saved, Side B temporary)
    $this->actingAs($user)
        ->post(route('games.store', ['current_team' => $slug]), [
            'game_mode' => GameMode::Regular->value,
            'status' => GameStatus::Ready->value,
            'competition_name' => 'Friendly Match',
            'teams' => [
                'A' => [
                    'basketball_team_id' => $teamA->id,
                    'team_name_snapshot' => 'Saved A',
                    'short_name_snapshot' => 'SVA',
                    'team_color_snapshot' => '#1E40AF',
                    'secondary_color_snapshot' => '#FACC15',
                    'logo_snapshot' => 'https://example.com/saved-a.png',
                    'players' => [
                        [
                            'player_id' => $playerA->id,
                            'player_name_snapshot' => 'Player A1',
                            'jersey_number_snapshot' => '1',
                            'is_starter' => true,
                        ],
                    ],
                ],
                'B' => [
                    'basketball_team_id' => null,
                    'team_name_snapshot' => 'Temp Squad',
                    'short_name_snapshot' => 'TMP',
                    'team_color_snapshot' => '#DC2626',
                    'secondary_color_snapshot' => '#FFFFFF',
                    'logo_snapshot' => 'https://example.com/temp-b.png',
                    'players' => [
                        [
                            'player_id' => null,
                            'player_name_snapshot' => 'Temp Player',
                            'jersey_number_snapshot' => '99',
                            'is_starter' => true,
                        ],
                    ],
                ],
            ],
            'officials' => [
                ['role' => 'Crew Chief', 'name_snapshot' => 'Ref One'],
            ],
        ])
        ->assertRedirect();

    $regularGame = Game::query()->where('competition_name', 'Friendly Match')->firstOrFail();

    $savedSnapshot = $regularGame->gameTeams()->where('side', 'A')->firstOrFail();
    $tempSnapshot = $regularGame->gameTeams()->where('side', 'B')->firstOrFail();

    expect($savedSnapshot->team_color_snapshot)->toBe('#1E40AF')
        ->and($savedSnapshot->secondary_color_snapshot)->toBe('#FACC15')
        ->and($savedSnapshot->logo_snapshot)->toBe('https://example.com/saved-a.png')
        ->and($tempSnapshot->team_color_snapshot)->toBe('#DC2626')
        ->and($tempSnapshot->secondary_color_snapshot)->toBe('#FFFFFF')
        ->and($tempSnapshot->logo_snapshot)->toBe('https://example.com/temp-b.png');

    $this->actingAs($user)
        ->get(route('games.show', ['current_team' => $slug, 'game' => $regularGame->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('games/Show')
            ->where('game.canEditSetup', true),
        );

    // Update Regular Game before start
    $this->actingAs($user)
        ->patch(route('games.update', ['current_team' => $slug, 'game' => $regularGame->id]), [
            'competition_name' => 'Friendly Match Updated',
        ])
        ->assertRedirect();

    expect($regularGame->fresh()->competition_name)->toBe('Friendly Match Updated');

    // Create Tournament Game
    $this->actingAs($user)
        ->post(route('games.store', ['current_team' => $slug]), [
            'game_mode' => GameMode::Tournament->value,
            'tournament_id' => $tournament->id,
            'status' => GameStatus::Ready->value,
            'teams' => [
                'A' => [
                    'basketball_team_id' => $teamA->id,
                    'team_name_snapshot' => 'Saved A',
                    'team_color_snapshot' => '#1E40AF',
                    'players' => [
                        [
                            'player_id' => $playerA->id,
                            'player_name_snapshot' => 'Player A1',
                            'jersey_number_snapshot' => '1',
                        ],
                    ],
                ],
                'B' => [
                    'basketball_team_id' => $teamB->id,
                    'team_name_snapshot' => 'Saved B',
                    'team_color_snapshot' => '#DC2626',
                    'players' => [
                        [
                            'player_id' => $playerB->id,
                            'player_name_snapshot' => 'Player B1',
                            'jersey_number_snapshot' => '2',
                        ],
                    ],
                ],
            ],
        ])
        ->assertRedirect();

    $tournamentGame = Game::query()->where('tournament_id', $tournament->id)->firstOrFail();

    // Mark game LIVE -> cannot edit or delete via setup
    $tournamentGame->update(['status' => GameStatus::Live, 'started_at' => now()]);

    $this->actingAs($user)
        ->get(route('games.edit', ['current_team' => $slug, 'game' => $tournamentGame->id]))
        ->assertRedirect(route('games.show', ['current_team' => $slug, 'game' => $tournamentGame->id]));

    $this->actingAs($user)
        ->patch(route('games.update', ['current_team' => $slug, 'game' => $tournamentGame->id]), [
            'competition_name' => 'Should Fail',
        ])
        ->assertSessionHasErrors('status');

    $this->actingAs($user)
        ->delete(route('games.destroy', ['current_team' => $slug, 'game' => $tournamentGame->id]))
        ->assertSessionHasErrors('status');
});
