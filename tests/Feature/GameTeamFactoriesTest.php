<?php

use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\GameTeam;
use Database\Factories\GameTeamFactory;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    GameTeamFactory::resetAllocations();
});

test('default game team factory produces valid attributes', function () {
    $gameTeam = GameTeam::factory()->create();

    expect($gameTeam)->toBeInstanceOf(GameTeam::class)
        ->and($gameTeam->id)->toBeGreaterThan(0)
        ->and($gameTeam->game)->toBeInstanceOf(Game::class)
        ->and($gameTeam->game_id)->toBe($gameTeam->game->id)
        ->and($gameTeam->basketball_team_id)->toBeNull()
        ->and($gameTeam->side)->toBe('A')
        ->and($gameTeam->team_name_snapshot)->not->toBeEmpty()
        ->and($gameTeam->team_color_snapshot)->toBe('#1E40AF')
        ->and($gameTeam->final_score)->toBe(0);
});

test('factory can create side A team', function () {
    $game = Game::factory()->create();
    $teamA = GameTeam::factory()->for($game)->sideA()->create();

    expect($teamA->side)->toBe('A')
        ->and($teamA->isSideA())->toBeTrue()
        ->and($teamA->isSideB())->toBeFalse();
});

test('factory can create side B team', function () {
    $game = Game::factory()->create();
    $teamB = GameTeam::factory()->for($game)->sideB()->create();

    expect($teamB->side)->toBe('B')
        ->and($teamB->isSideB())->toBeTrue()
        ->and($teamB->isSideA())->toBeFalse();
});

test('batch create of 2 teams for same game produces sides A and B', function () {
    $game = Game::factory()->create();

    $teams = GameTeam::factory()
        ->count(2)
        ->for($game)
        ->create();

    expect($teams)->toHaveCount(2)
        ->and($teams->pluck('side')->all())->toBe(['A', 'B'])
        ->and($game->teamA->id)->toBe($teams[0]->id)
        ->and($game->teamB->id)->toBe($teams[1]->id);
});

test('batch make of 2 teams for same game produces sides A and B in memory', function () {
    $game = Game::factory()->create();

    $teams = GameTeam::factory()
        ->count(2)
        ->for($game)
        ->make();

    expect($teams)->toHaveCount(2)
        ->and($teams[0]->exists)->toBeFalse()
        ->and($teams[1]->exists)->toBeFalse()
        ->and($teams->pluck('side')->all())->toBe(['A', 'B'])
        ->and(GameTeam::where('game_id', $game->id)->count())->toBe(0);
});

test('creating a third team for the same game throws overflow exception', function () {
    $game = Game::factory()->create();

    GameTeam::factory()->count(2)->for($game)->create();

    expect(fn () => GameTeam::factory()->for($game)->create())
        ->toThrow(OverflowException::class, "Both sides (A and B) are already allocated for game [ID: {$game->id}].");
});

test('making a third team for the same game throws overflow exception', function () {
    $game = Game::factory()->create();

    GameTeam::factory()->count(2)->for($game)->make();

    expect(fn () => GameTeam::factory()->for($game)->make())
        ->toThrow(OverflowException::class, "Both sides (A and B) are already allocated for game [ID: {$game->id}].");
});

test('master basketball team populates snapshots automatically', function () {
    $masterTeam = BasketballTeam::factory()->create([
        'name' => 'Jakarta Thunder',
        'short_name' => 'JKT',
        'primary_color' => '#FF5500',
        'logo' => 'logos/jakarta.png',
    ]);

    $gameTeam = GameTeam::factory()
        ->fromBasketballTeam($masterTeam)
        ->create();

    expect($gameTeam->basketball_team_id)->toBe($masterTeam->id)
        ->and($gameTeam->isTemporary())->toBeFalse()
        ->and($gameTeam->team_name_snapshot)->toBe('Jakarta Thunder')
        ->and($gameTeam->short_name_snapshot)->toBe('JKT')
        ->and($gameTeam->team_color_snapshot)->toBe('#FF5500')
        ->and($gameTeam->logo_snapshot)->toBe('logos/jakarta.png');
});

test('explicit snapshot overrides are preserved when linked to master team', function () {
    $masterTeam = BasketballTeam::factory()->create([
        'name' => 'Jakarta Thunder',
        'short_name' => 'JKT',
        'primary_color' => '#FF5500',
        'logo' => 'logos/jakarta.png',
    ]);

    $gameTeam = GameTeam::factory()
        ->for($masterTeam)
        ->state([
            'team_name_snapshot' => 'Custom Override Name',
            'short_name_snapshot' => 'OVR',
            'team_color_snapshot' => '#000000',
            'logo_snapshot' => 'logos/custom.png',
        ])
        ->create();

    expect($gameTeam->basketball_team_id)->toBe($masterTeam->id)
        ->and($gameTeam->team_name_snapshot)->toBe('Custom Override Name')
        ->and($gameTeam->short_name_snapshot)->toBe('OVR')
        ->and($gameTeam->team_color_snapshot)->toBe('#000000')
        ->and($gameTeam->logo_snapshot)->toBe('logos/custom.png');
});

test('temporary team can be created without master basketball team', function () {
    $gameTeam = GameTeam::factory()->temporary()->create();

    expect($gameTeam->basketball_team_id)->toBeNull()
        ->and($gameTeam->isTemporary())->toBeTrue()
        ->and($gameTeam->team_name_snapshot)->not->toBeEmpty()
        ->and(BasketballTeam::count())->toBe(0);
});

test('make does not persist game team record', function () {
    $game = Game::factory()->create();

    $gameTeam = GameTeam::factory()->for($game)->make();

    expect($gameTeam->exists)->toBeFalse()
        ->and($gameTeam->game_id)->toBe($game->id)
        ->and(GameTeam::count())->toBe(0);
});

test('create persists game team record in postgresql', function () {
    $game = Game::factory()->create();

    $gameTeam = GameTeam::factory()->for($game)->create();

    $fresh = GameTeam::find($gameTeam->id);

    expect($fresh)->not->toBeNull()
        ->and($fresh->game_id)->toBe($game->id)
        ->and($fresh->side)->toBe('A');
});

test('snapshot remains unchanged after master basketball team is updated', function () {
    $masterTeam = BasketballTeam::factory()->create([
        'name' => 'Original Lions',
        'short_name' => 'ORL',
        'primary_color' => '#112233',
        'logo' => 'logos/original.png',
    ]);

    $gameTeam = GameTeam::factory()
        ->fromBasketballTeam($masterTeam)
        ->create();

    $masterTeam->update([
        'name' => 'Renamed Tigers',
        'short_name' => 'RNT',
        'primary_color' => '#998877',
        'logo' => 'logos/renamed.png',
    ]);

    $freshGameTeam = GameTeam::find($gameTeam->id);

    expect($freshGameTeam->team_name_snapshot)->toBe('Original Lions')
        ->and($freshGameTeam->short_name_snapshot)->toBe('ORL')
        ->and($freshGameTeam->team_color_snapshot)->toBe('#112233')
        ->and($freshGameTeam->logo_snapshot)->toBe('logos/original.png');
});

test('two different games can each have a side A team', function () {
    $game1 = Game::factory()->create();
    $game2 = Game::factory()->create();

    $team1 = GameTeam::factory()->for($game1)->sideA()->create();
    $team2 = GameTeam::factory()->for($game2)->sideA()->create();

    expect($team1->side)->toBe('A')
        ->and($team2->side)->toBe('A')
        ->and($team1->game_id)->toBe($game1->id)
        ->and($team2->game_id)->toBe($game2->id);
});

test('state and for in different call orders do not cause side conflicts', function () {
    $game = Game::factory()->create();
    $masterA = BasketballTeam::factory()->create(['name' => 'Team Alpha']);
    $masterB = BasketballTeam::factory()->create(['name' => 'Team Beta']);

    $teamA = GameTeam::factory()->sideA()->for($game)->fromBasketballTeam($masterA)->create();
    $teamB = GameTeam::factory()->fromBasketballTeam($masterB)->for($game)->create();

    expect($teamA->side)->toBe('A')
        ->and($teamA->team_name_snapshot)->toBe('Team Alpha')
        ->and($teamB->side)->toBe('B')
        ->and($teamB->team_name_snapshot)->toBe('Team Beta');
});

test('duplicate explicit side A on same game throws overflow exception via create', function () {
    $game = Game::factory()->create();

    GameTeam::factory()->for($game)->sideA()->create();

    expect(fn () => GameTeam::factory()->for($game)->sideA()->create())
        ->toThrow(OverflowException::class, "Side A is already allocated for game [ID: {$game->id}].");
});

test('duplicate explicit side B on same game throws overflow exception via create', function () {
    $game = Game::factory()->create();

    GameTeam::factory()->for($game)->sideB()->create();

    expect(fn () => GameTeam::factory()->for($game)->sideB()->create())
        ->toThrow(OverflowException::class, "Side B is already allocated for game [ID: {$game->id}].");
});

test('explicit side A and side B combination succeeds on same game', function () {
    $game = Game::factory()->create();

    $teamA = GameTeam::factory()->for($game)->sideA()->create();
    $teamB = GameTeam::factory()->for($game)->sideB()->create();

    expect($teamA->side)->toBe('A')
        ->and($teamB->side)->toBe('B');
});

test('duplicate explicit side in batch make throws overflow exception', function () {
    $game = Game::factory()->create();

    expect(fn () => GameTeam::factory()->count(2)->for($game)->sideA()->make())
        ->toThrow(OverflowException::class, "Side A is already allocated for game [ID: {$game->id}].");
});

test('duplicate explicit side in batch create throws overflow exception', function () {
    $game = Game::factory()->create();

    expect(fn () => GameTeam::factory()->count(2)->for($game)->sideB()->create())
        ->toThrow(OverflowException::class, "Side B is already allocated for game [ID: {$game->id}].");
});

test('duplicate side inserted directly is rejected by database unique constraint', function () {
    $game = Game::factory()->create();

    GameTeam::factory()->for($game)->sideA()->create();

    expect(fn () => GameTeam::create([
        'game_id' => $game->id,
        'side' => 'A',
        'team_name_snapshot' => 'Direct Insert Team',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('secondary_color_snapshot is synced from master BasketballTeam and null for temporary teams', function () {
    $masterTeam = BasketballTeam::factory()->create([
        'primary_color' => '#112233',
        'secondary_color' => '#AABBCC',
        'logo' => 'logos/master.png',
    ]);

    $fromMaster = GameTeam::factory()->fromBasketballTeam($masterTeam)->create();
    $temporary = GameTeam::factory()->temporary()->create();

    expect($fromMaster->team_color_snapshot)->toBe('#112233')
        ->and($fromMaster->secondary_color_snapshot)->toBe('#AABBCC')
        ->and($fromMaster->logo_snapshot)->toBe('logos/master.png')
        ->and($temporary->secondary_color_snapshot)->toBeNull();
});
