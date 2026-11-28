<?php

use App\Actions\CreateGameSetup;
use App\Actions\EndGame;
use App\Actions\ManageGameOfficials;
use App\Actions\RecordGamePlay;
use App\Actions\StartGame;
use App\Actions\UpdateGameSetup;
use App\Enums\EventRole;
use App\Enums\EventType;
use App\Enums\GameMode;
use App\Enums\GameStatus;
use App\Enums\PeriodStatus;
use App\Enums\PeriodType;
use App\Enums\PossessionChangeSource;
use App\Models\BasketballTeam;
use App\Models\GameOfficial;
use App\Models\GamePeriod;
use App\Models\GamePlayer;
use App\Models\GamePossessionChange;
use App\Models\GameTeam;
use App\Models\Official;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentBasketballTeam;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

test('regular game setup with saved teams and players copies immutable snapshots and creates regulation period', function () {
    $user = User::factory()->create();

    $teamA = BasketballTeam::factory()->for($user)->create([
        'name' => 'Jakarta Thunder',
        'short_name' => 'JKT',
        'primary_color' => '#FF0000',
        'secondary_color' => '#111111',
        'logo' => 'logos/jkt.png',
    ]);
    $teamB = BasketballTeam::factory()->for($user)->create([
        'name' => 'Bandung Hawks',
        'short_name' => 'BDG',
        'primary_color' => '#0000FF',
        'secondary_color' => '#FFFFFF',
        'logo' => 'logos/bdg.png',
    ]);

    $playerA1 = Player::factory()->for($teamA)->create([
        'name' => 'Andi Wijaya',
        'jersey_number' => '7',
        'position' => 'Guard',
        'is_captain' => true,
    ]);
    $playerB1 = Player::factory()->for($teamB)->create([
        'name' => 'Budi Santoso',
        'jersey_number' => '12',
        'position' => 'Forward',
        'is_captain' => false,
    ]);

    $official = Official::factory()->for($user)->create([
        'first_name' => 'Surya',
        'last_name' => 'Pratama',
        'country' => 'Indonesia',
    ]);

    $game = app(CreateGameSetup::class)->execute($user, [
        'game_mode' => GameMode::Regular,
        'game_number' => 'REG-001',
        'venue' => 'Senayan Court',
        'coach_enabled' => true,
        'periods_count' => 1,
        'period_duration_seconds' => 600,
        'target_score' => 21,
        'overtime_target_points' => 2,
        'initial_possession_side' => 'A',
        'teams' => [
            'A' => [
                'basketball_team_id' => $teamA->id,
                'coach_name_snapshot' => 'Coach Adi',
                'players' => [
                    ['player_id' => $playerA1->id, 'is_starter' => true],
                ],
            ],
            'B' => [
                'basketball_team_id' => $teamB->id,
                'coach_name_snapshot' => 'Coach Rian',
                'players' => [
                    ['player_id' => $playerB1->id, 'is_starter' => true],
                ],
            ],
        ],
        'officials' => [
            ['official_id' => $official->id, 'role' => 'Referee', 'shirt_number' => '14'],
            ['name_snapshot' => 'Dewi Lestari', 'country_snapshot' => 'Indonesia', 'role' => 'Game Commissioner'],
        ],
    ]);

    expect($game->game_mode)->toBe(GameMode::Regular)
        ->and($game->tournament_id)->toBeNull()
        ->and($game->status)->toBe(GameStatus::Ready)
        ->and($game->coach_enabled)->toBeTrue()
        ->and($game->gameTeams)->toHaveCount(2)
        ->and($game->gamePeriods)->toHaveCount(1)
        ->and($game->gameOfficials)->toHaveCount(2);

    $gameTeamA = $game->gameTeams->firstWhere('side', 'A');
    expect($gameTeamA->team_name_snapshot)->toBe('Jakarta Thunder')
        ->and($gameTeamA->short_name_snapshot)->toBe('JKT')
        ->and($gameTeamA->team_color_snapshot)->toBe('#FF0000')
        ->and($gameTeamA->secondary_color_snapshot)->toBe('#111111')
        ->and($gameTeamA->logo_snapshot)->toBe('logos/jkt.png')
        ->and($gameTeamA->coach_name_snapshot)->toBe('Coach Adi')
        ->and($gameTeamA->gamePlayers)->toHaveCount(1);

    $gamePlayerA = $gameTeamA->gamePlayers->first();
    expect($gamePlayerA->player_name_snapshot)->toBe('Andi Wijaya')
        ->and($gamePlayerA->jersey_number_snapshot)->toBe('7')
        ->and($gamePlayerA->is_captain)->toBeTrue()
        ->and($gamePlayerA->is_starter)->toBeTrue();

    $period1 = $game->gamePeriods->first();
    expect($period1->period_number)->toBe(1)
        ->and($period1->period_type)->toBe(PeriodType::Regulation)
        ->and($period1->duration_seconds)->toBe(600)
        ->and($period1->status)->toBe(PeriodStatus::Pending);

    expect($game->possession_game_team_id)->toBe($gameTeamA->id)
        ->and(GamePossessionChange::where('game_id', $game->id)->where('change_source', PossessionChangeSource::Initial)->count())->toBe(1);

    // Mutating master data afterward must NOT alter historical snapshots
    $teamA->update(['name' => 'Renamed Master', 'short_name' => 'RNM', 'primary_color' => '#00FF00']);
    $playerA1->update(['name' => 'Renamed Player', 'jersey_number' => '99']);
    $official->update(['first_name' => 'Changed', 'last_name' => 'Official']);

    expect($gameTeamA->fresh()->team_name_snapshot)->toBe('Jakarta Thunder')
        ->and($gameTeamA->fresh()->short_name_snapshot)->toBe('JKT')
        ->and($gamePlayerA->fresh()->player_name_snapshot)->toBe('Andi Wijaya')
        ->and($gamePlayerA->fresh()->jersey_number_snapshot)->toBe('7')
        ->and($game->gameOfficials()->where('official_id', $official->id)->first()->name_snapshot)->toBe('Surya Pratama');
});

test('regular game setup supports temporary teams and players without creating master records', function () {
    $user = User::factory()->create();
    $initialMasterTeams = BasketballTeam::count();
    $initialMasterPlayers = Player::count();

    $game = app(CreateGameSetup::class)->execute($user, [
        'game_mode' => 'REGULAR',
        'status' => GameStatus::Draft,
        'teams' => [
            'A' => [
                'team_name_snapshot' => 'Streetball East',
                'short_name_snapshot' => 'EAST',
                'team_color_snapshot' => '#E11D48',
                'secondary_color_snapshot' => '#0F172A',
                'coach_name_snapshot' => 'Coach Temp A',
                'players' => [
                    ['player_name_snapshot' => 'Temp One', 'jersey_number_snapshot' => '1', 'is_starter' => true],
                    ['player_name_snapshot' => 'Temp Two', 'jersey_number_snapshot' => '2', 'is_captain' => true],
                ],
            ],
            'B' => [
                'team_name_snapshot' => 'Streetball West',
                'short_name_snapshot' => 'WEST',
                'team_color_snapshot' => '#2563EB',
                'players' => [
                    ['player_name_snapshot' => 'Temp Three', 'jersey_number_snapshot' => '3'],
                ],
            ],
        ],
    ]);

    expect($game->status)->toBe(GameStatus::Draft)
        ->and(BasketballTeam::count())->toBe($initialMasterTeams)
        ->and(Player::count())->toBe($initialMasterPlayers);

    $teamA = $game->gameTeams->firstWhere('side', 'A');
    expect($teamA->isTemporary())->toBeTrue()
        ->and($teamA->basketball_team_id)->toBeNull()
        ->and($teamA->gamePlayers)->toHaveCount(2)
        ->and($teamA->gamePlayers->every(fn (GamePlayer $gp) => $gp->isTemporary()))->toBeTrue();
});

test('tournament game setup validates registered participants and roster membership', function () {
    $user = User::factory()->create();
    $tournament = Tournament::factory()->for($user, 'creator')->create();

    $teamA = BasketballTeam::factory()->for($user)->create();
    $teamB = BasketballTeam::factory()->for($user)->create();
    $unregisteredTeam = BasketballTeam::factory()->for($user)->create();

    TournamentBasketballTeam::factory()->active()->create([
        'tournament_id' => $tournament->id,
        'basketball_team_id' => $teamA->id,
    ]);
    TournamentBasketballTeam::factory()->active()->create([
        'tournament_id' => $tournament->id,
        'basketball_team_id' => $teamB->id,
    ]);

    $playerA = Player::factory()->for($teamA)->create(['jersey_number' => '5']);
    $playerB = Player::factory()->for($teamB)->create(['jersey_number' => '8']);

    $action = app(CreateGameSetup::class);

    // Unregistered team rejected
    expect(fn () => $action->execute($user, [
        'game_mode' => GameMode::Tournament,
        'tournament_id' => $tournament->id,
        'teams' => [
            'A' => ['basketball_team_id' => $teamA->id, 'players' => [['player_id' => $playerA->id]]],
            'B' => ['basketball_team_id' => $unregisteredTeam->id, 'players' => []],
        ],
    ]))->toThrow(ValidationException::class);

    // Cross-team player rejected
    expect(fn () => $action->execute($user, [
        'game_mode' => GameMode::Tournament,
        'tournament_id' => $tournament->id,
        'teams' => [
            'A' => ['basketball_team_id' => $teamA->id, 'players' => [['player_id' => $playerB->id]]],
            'B' => ['basketball_team_id' => $teamB->id, 'players' => [['player_id' => $playerB->id]]],
        ],
    ]))->toThrow(ValidationException::class);

    // Temporary player rejected in tournament mode
    expect(fn () => $action->execute($user, [
        'game_mode' => GameMode::Tournament,
        'tournament_id' => $tournament->id,
        'teams' => [
            'A' => ['basketball_team_id' => $teamA->id, 'players' => [['player_name_snapshot' => 'Adhoc', 'jersey_number_snapshot' => '9']]],
            'B' => ['basketball_team_id' => $teamB->id, 'players' => [['player_id' => $playerB->id]]],
        ],
    ]))->toThrow(ValidationException::class);

    // Valid tournament game creation
    $game = $action->execute($user, [
        'game_mode' => GameMode::Tournament,
        'tournament_id' => $tournament->id,
        'teams' => [
            'A' => ['basketball_team_id' => $teamA->id, 'players' => [['player_id' => $playerA->id]]],
            'B' => ['basketball_team_id' => $teamB->id, 'players' => [['player_id' => $playerB->id]]],
        ],
    ]);

    expect($game->game_mode)->toBe(GameMode::Tournament)
        ->and($game->tournament_id)->toBe($tournament->id)
        ->and($game->competition_name)->toBe($tournament->name);
});

test('officials management validates roles, prevents duplicates, and enforces ownership', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();

    $official = Official::factory()->for($owner)->create(['first_name' => 'Bima', 'last_name' => 'Sakti']);
    $otherOfficial = Official::factory()->for($otherUser)->create();

    $game = app(CreateGameSetup::class)->execute($owner, [
        'game_mode' => GameMode::Regular,
        'teams' => [
            'A' => ['team_name_snapshot' => 'Alpha', 'players' => []],
            'B' => ['team_name_snapshot' => 'Beta', 'players' => []],
        ],
    ]);

    $manageOfficials = app(ManageGameOfficials::class);

    // Unauthorized user rejected
    expect(fn () => $manageOfficials->execute($game, $otherUser, [
        ['name_snapshot' => 'Intruder', 'role' => 'Referee'],
    ]))->toThrow(AuthorizationException::class);

    // Other user's master official rejected
    expect(fn () => $manageOfficials->execute($game, $owner, [
        ['official_id' => $otherOfficial->id, 'role' => 'Referee'],
    ]))->toThrow(AuthorizationException::class);

    // Invalid role rejected
    expect(fn () => $manageOfficials->execute($game, $owner, [
        ['official_id' => $official->id, 'role' => 'Waterboy'],
    ]))->toThrow(ValidationException::class);

    // Duplicate official_id rejected
    expect(fn () => $manageOfficials->execute($game, $owner, [
        ['official_id' => $official->id, 'role' => 'Referee'],
        ['official_id' => $official->id, 'role' => 'Chair'],
    ]))->toThrow(ValidationException::class);

    // Valid sync with Referee + Chair
    $synced = $manageOfficials->execute($game, $owner, [
        ['official_id' => $official->id, 'role' => 'referee', 'shirt_number' => '01'],
        ['name_snapshot' => 'Rina Kusuma', 'role' => 'chair'],
    ]);

    expect($synced)->toHaveCount(2)
        ->and($synced[0]->role)->toBe('Referee')
        ->and($synced[0]->name_snapshot)->toBe('Bima Sakti')
        ->and($synced[1]->role)->toBe('Chair')
        ->and(GameOfficial::where('game_id', $game->id)->count())->toBe(2);
});

test('ownership checks reject cross-user teams, tournaments, and setup edits', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();

    $otherTeam = BasketballTeam::factory()->for($otherUser)->create();
    $otherTournament = Tournament::factory()->for($otherUser, 'creator')->create();

    $createAction = app(CreateGameSetup::class);

    expect(fn () => $createAction->execute($owner, [
        'game_mode' => GameMode::Regular,
        'teams' => [
            'A' => ['basketball_team_id' => $otherTeam->id, 'players' => []],
            'B' => ['team_name_snapshot' => 'Local Team', 'players' => []],
        ],
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => $createAction->execute($owner, [
        'game_mode' => GameMode::Tournament,
        'tournament_id' => $otherTournament->id,
        'teams' => [
            'A' => ['team_name_snapshot' => 'A', 'players' => []],
            'B' => ['team_name_snapshot' => 'B', 'players' => []],
        ],
    ]))->toThrow(AuthorizationException::class);

    $game = $createAction->execute($owner, [
        'game_mode' => GameMode::Regular,
        'teams' => [
            'A' => ['team_name_snapshot' => 'Alpha', 'players' => []],
            'B' => ['team_name_snapshot' => 'Beta', 'players' => []],
        ],
    ]);

    expect(fn () => app(UpdateGameSetup::class)->execute($game, $otherUser, [
        'venue' => 'Hacked Venue',
    ]))->toThrow(AuthorizationException::class);
});

test('game setup can be edited before start and protects snapshots and periods after start', function () {
    $user = User::factory()->create();
    $createAction = app(CreateGameSetup::class);
    $updateAction = app(UpdateGameSetup::class);

    $game = $createAction->execute($user, [
        'game_mode' => GameMode::Regular,
        'status' => GameStatus::Draft,
        'venue' => 'Old Arena',
        'period_duration_seconds' => 600,
        'initial_possession_side' => 'A',
        'teams' => [
            'A' => [
                'team_name_snapshot' => 'Alpha',
                'players' => [
                    ['player_name_snapshot' => 'Player A1', 'jersey_number_snapshot' => '10'],
                ],
            ],
            'B' => [
                'team_name_snapshot' => 'Beta',
                'players' => [
                    ['player_name_snapshot' => 'Player B1', 'jersey_number_snapshot' => '20'],
                ],
            ],
        ],
    ]);

    // Pre-start edit updates config, teams, periods without duplicating periods or initial possession logs
    $updated = $updateAction->execute($game, $user, [
        'status' => GameStatus::Ready,
        'venue' => 'New Arena',
        'period_duration_seconds' => 480,
        'initial_possession_side' => 'B',
        'teams' => [
            'A' => [
                'team_name_snapshot' => 'Alpha Updated',
                'players' => [
                    ['player_name_snapshot' => 'Player A1 New', 'jersey_number_snapshot' => '11'],
                ],
            ],
            'B' => [
                'team_name_snapshot' => 'Beta Updated',
                'players' => [
                    ['player_name_snapshot' => 'Player B1 New', 'jersey_number_snapshot' => '22'],
                ],
            ],
        ],
    ]);

    $teamB = $updated->gameTeams->firstWhere('side', 'B');
    expect($updated->status)->toBe(GameStatus::Ready)
        ->and($updated->venue)->toBe('New Arena')
        ->and($updated->period_duration_seconds)->toBe(480)
        ->and($updated->clock_remaining_seconds)->toBe(480)
        ->and($updated->possession_game_team_id)->toBe($teamB->id)
        ->and(GamePeriod::where('game_id', $updated->id)->count())->toBe(1)
        ->and($updated->gamePeriods->first()->duration_seconds)->toBe(480)
        ->and(GamePossessionChange::where('game_id', $updated->id)->where('change_source', PossessionChangeSource::Initial)->count())->toBe(1);

    // Start game via StartGame lifecycle action -> integrates with created GamePeriod
    $liveGame = app(StartGame::class)->execute($updated, null, $user->id);
    $livePeriod = $liveGame->gamePeriods->first();
    $teamA = $liveGame->gameTeams->firstWhere('side', 'A');
    $playerA = $teamA->gamePlayers->first();

    expect($liveGame->status)->toBe(GameStatus::Live)
        ->and($livePeriod->status)->toBe(PeriodStatus::Live)
        ->and(GamePeriod::where('game_id', $liveGame->id)->count())->toBe(1);

    // Record a play using the setup player
    app(RecordGamePlay::class)->execute($liveGame, [
        'game_period_id' => $livePeriod->id,
        'events' => [
            [
                'event_role' => EventRole::Primary,
                'event_type' => EventType::Made,
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA->id,
                'shot_value' => 2,
            ],
        ],
    ]);

    // After start: mutating teams/players/rules is rejected, preserving snapshots & event history
    expect(fn () => $updateAction->execute($liveGame, $user, [
        'teams' => [
            'A' => ['team_name_snapshot' => 'Mutated', 'players' => []],
            'B' => ['team_name_snapshot' => 'Mutated B', 'players' => []],
        ],
    ]))->toThrow(ValidationException::class);

    expect(fn () => $updateAction->execute($liveGame, $user, [
        'period_duration_seconds' => 300,
    ]))->toThrow(ValidationException::class);

    // Safe metadata (e.g. court) can still be updated while LIVE without touching snapshots
    $metadataUpdated = $updateAction->execute($liveGame, $user, [
        'court' => 'Court 2',
    ]);
    expect($metadataUpdated->court)->toBe('Court 2')
        ->and(GameTeam::find($teamA->id)->team_name_snapshot)->toBe('Alpha Updated')
        ->and(GamePlayer::find($playerA->id)->player_name_snapshot)->toBe('Player A1 New');

    // Finished games reject all setup edits
    $finishedGame = app(EndGame::class)->execute($metadataUpdated, $user->id, operatorConfirmed: true);
    expect(fn () => $updateAction->execute($finishedGame, $user, ['court' => 'Court 3']))
        ->toThrow(ValidationException::class);
});
