<?php

use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use App\Models\Player;
use Database\Factories\GamePlayerFactory;
use Database\Factories\GameTeamFactory;
use Database\Factories\PlayerFactory;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    PlayerFactory::resetAllocations();
    GameTeamFactory::resetAllocations();
    GamePlayerFactory::resetAllocations();
});

test('default game player factory produces valid attributes', function () {
    $gamePlayer = GamePlayer::factory()->create();

    expect($gamePlayer)->toBeInstanceOf(GamePlayer::class)
        ->and($gamePlayer->id)->toBeGreaterThan(0)
        ->and($gamePlayer->gameTeam)->toBeInstanceOf(GameTeam::class)
        ->and($gamePlayer->game_team_id)->toBe($gamePlayer->gameTeam->id)
        ->and($gamePlayer->player_id)->toBeNull()
        ->and($gamePlayer->player_name_snapshot)->not->toBeEmpty()
        ->and($gamePlayer->jersey_number_snapshot)->not->toBeEmpty()
        ->and($gamePlayer->is_captain)->toBeFalse()
        ->and($gamePlayer->is_starter)->toBeFalse()
        ->and($gamePlayer->is_active)->toBeTrue();
});

test('game player can be created from master player and copies snapshots', function () {
    $team = BasketballTeam::factory()->create();
    $player = Player::factory()->for($team)->captain()->create([
        'name' => 'Budi Santoso',
        'jersey_number' => '7',
        'photo' => 'players/budi.png',
        'position' => 'Guard',
    ]);
    $gameTeam = GameTeam::factory()->fromBasketballTeam($team)->create();

    $gamePlayer = GamePlayer::factory()
        ->for($gameTeam)
        ->fromPlayer($player)
        ->create();

    expect($gamePlayer->player_id)->toBe($player->id)
        ->and($gamePlayer->game_team_id)->toBe($gameTeam->id)
        ->and($gamePlayer->isTemporary())->toBeFalse()
        ->and($gamePlayer->player_name_snapshot)->toBe('Budi Santoso')
        ->and($gamePlayer->jersey_number_snapshot)->toBe('7')
        ->and($gamePlayer->photo_snapshot)->toBe('players/budi.png')
        ->and($gamePlayer->position_snapshot)->toBe('Guard')
        ->and($gamePlayer->is_captain)->toBeTrue();
});

test('fromPlayer without explicit game team creates matching game team for players basketball team', function () {
    $team = BasketballTeam::factory()->create(['name' => 'Bandung Hawks']);
    $player = Player::factory()->for($team)->create();

    $gamePlayer = GamePlayer::factory()
        ->fromPlayer($player)
        ->create();

    expect($gamePlayer->player_id)->toBe($player->id)
        ->and($gamePlayer->gameTeam->basketball_team_id)->toBe($team->id)
        ->and($gamePlayer->gameTeam->team_name_snapshot)->toBe('Bandung Hawks');
});

test('explicit snapshot overrides are preserved when linked to master player', function () {
    $team = BasketballTeam::factory()->create();
    $player = Player::factory()->for($team)->captain()->create([
        'name' => 'Master Name',
        'jersey_number' => '10',
        'photo' => 'players/master.png',
        'position' => 'Forward',
    ]);
    $gameTeam = GameTeam::factory()->fromBasketballTeam($team)->create();

    $gamePlayer = GamePlayer::factory()
        ->for($gameTeam)
        ->fromPlayer($player)
        ->state([
            'player_name_snapshot' => 'Override Name',
            'jersey_number_snapshot' => '99',
            'photo_snapshot' => 'players/override.png',
            'position_snapshot' => 'Center',
            'is_captain' => false,
        ])
        ->create();

    expect($gamePlayer->player_id)->toBe($player->id)
        ->and($gamePlayer->player_name_snapshot)->toBe('Override Name')
        ->and($gamePlayer->jersey_number_snapshot)->toBe('99')
        ->and($gamePlayer->photo_snapshot)->toBe('players/override.png')
        ->and($gamePlayer->position_snapshot)->toBe('Center')
        ->and($gamePlayer->is_captain)->toBeFalse();
});

test('temporary player can be created without master player', function () {
    $gameTeam = GameTeam::factory()->create();

    $gamePlayer = GamePlayer::factory()
        ->for($gameTeam)
        ->temporary()
        ->create();

    expect($gamePlayer->player_id)->toBeNull()
        ->and($gamePlayer->isTemporary())->toBeTrue()
        ->and($gamePlayer->player_name_snapshot)->not->toBeEmpty()
        ->and($gamePlayer->jersey_number_snapshot)->not->toBeEmpty()
        ->and(Player::count())->toBe(0);
});

test('make does not persist game player or create new game team when game team is provided', function () {
    $gameTeam = GameTeam::factory()->create();

    $gamePlayer = GamePlayer::factory()
        ->for($gameTeam)
        ->make();

    expect($gamePlayer->exists)->toBeFalse()
        ->and($gamePlayer->game_team_id)->toBe($gameTeam->id)
        ->and(GamePlayer::count())->toBe(0)
        ->and(GameTeam::count())->toBe(1);
});

test('create persists game player in postgresql', function () {
    $gameTeam = GameTeam::factory()->create();

    $gamePlayer = GamePlayer::factory()
        ->for($gameTeam)
        ->starter()
        ->create();

    $fresh = GamePlayer::find($gamePlayer->id);

    expect($fresh)->not->toBeNull()
        ->and($fresh->game_team_id)->toBe($gameTeam->id)
        ->and($fresh->is_starter)->toBeTrue();
});

test('snapshot remains unchanged after master player is updated', function () {
    $team = BasketballTeam::factory()->create();
    $player = Player::factory()->for($team)->create([
        'name' => 'Original Player',
        'jersey_number' => '12',
        'photo' => 'players/orig.png',
        'position' => 'Guard',
    ]);
    $gameTeam = GameTeam::factory()->fromBasketballTeam($team)->create();

    $gamePlayer = GamePlayer::factory()
        ->for($gameTeam)
        ->fromPlayer($player)
        ->create();

    $player->update([
        'name' => 'Updated Player',
        'jersey_number' => '24',
        'photo' => 'players/updated.png',
        'position' => 'Center',
    ]);

    $fresh = GamePlayer::find($gamePlayer->id);

    expect($fresh->player_name_snapshot)->toBe('Original Player')
        ->and($fresh->jersey_number_snapshot)->toBe('12')
        ->and($fresh->photo_snapshot)->toBe('players/orig.png')
        ->and($fresh->position_snapshot)->toBe('Guard');
});

test('batch create produces unique jersey numbers within same game team', function () {
    $gameTeam = GameTeam::factory()->create();

    $players = GamePlayer::factory()
        ->count(10)
        ->for($gameTeam)
        ->create();

    $jerseys = $players->pluck('jersey_number_snapshot')->all();

    expect($players)->toHaveCount(10)
        ->and(count($jerseys))->toBe(count(array_unique($jerseys)));
});

test('batch make produces unique jersey numbers within same game team', function () {
    $gameTeam = GameTeam::factory()->create();

    $players = GamePlayer::factory()
        ->count(10)
        ->for($gameTeam)
        ->make();

    $jerseys = $players->pluck('jersey_number_snapshot')->all();

    expect($players)->toHaveCount(10)
        ->and($players[0]->exists)->toBeFalse()
        ->and(count($jerseys))->toBe(count(array_unique($jerseys)))
        ->and(GamePlayer::count())->toBe(0);
});

test('same jersey number is allowed on different game teams', function () {
    $game = Game::factory()->create();
    $teamA = GameTeam::factory()->for($game)->sideA()->create();
    $teamB = GameTeam::factory()->for($game)->sideB()->create();

    $playerA = GamePlayer::factory()->for($teamA)->create(['jersey_number_snapshot' => '23']);
    $playerB = GamePlayer::factory()->for($teamB)->create(['jersey_number_snapshot' => '23']);

    expect($playerA->jersey_number_snapshot)->toBe('23')
        ->and($playerB->jersey_number_snapshot)->toBe('23')
        ->and($playerA->game_team_id)->toBe($teamA->id)
        ->and($playerB->game_team_id)->toBe($teamB->id);
});

test('existing jersey numbers in database are not reallocated', function () {
    $gameTeam = GameTeam::factory()->create();

    for ($i = 0; $i < 99; $i++) {
        GamePlayer::factory()->for($gameTeam)->create(['jersey_number_snapshot' => (string) $i]);
    }

    $lastPlayer = GamePlayer::factory()->for($gameTeam)->create();

    expect($lastPlayer->jersey_number_snapshot)->toBe('99');
});

test('duplicate explicit jersey number on same game team throws overflow exception', function () {
    $gameTeam = GameTeam::factory()->create();

    GamePlayer::factory()->for($gameTeam)->create(['jersey_number_snapshot' => '15']);

    expect(fn () => GamePlayer::factory()->for($gameTeam)->create(['jersey_number_snapshot' => '15']))
        ->toThrow(OverflowException::class, "Jersey number 15 is already allocated for game team [ID: {$gameTeam->id}].");
});

test('duplicate explicit jersey number in batch make throws overflow exception', function () {
    $gameTeam = GameTeam::factory()->create();

    expect(fn () => GamePlayer::factory()->count(2)->for($gameTeam)->make(['jersey_number_snapshot' => '15']))
        ->toThrow(OverflowException::class, "Jersey number 15 is already allocated for game team [ID: {$gameTeam->id}].");
});

test('duplicate jersey inserted directly is rejected by database unique constraint', function () {
    $gameTeam = GameTeam::factory()->create();

    GamePlayer::factory()->for($gameTeam)->create(['jersey_number_snapshot' => '15']);

    expect(fn () => GamePlayer::create([
        'game_team_id' => $gameTeam->id,
        'player_name_snapshot' => 'Direct Insert',
        'jersey_number_snapshot' => '15',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('exceeding 100 players on same game team throws overflow exception', function () {
    $gameTeam = GameTeam::factory()->create();

    GamePlayer::factory()->count(100)->for($gameTeam)->create();

    expect(fn () => GamePlayer::factory()->for($gameTeam)->create())
        ->toThrow(OverflowException::class, "No available jersey numbers (0-99) left for game team [ID: {$gameTeam->id}].");
});

test('state and for in different call orders do not cause conflicts', function () {
    $team = BasketballTeam::factory()->create();
    $player = Player::factory()->for($team)->create(['jersey_number' => '8']);
    $gameTeam = GameTeam::factory()->fromBasketballTeam($team)->create();

    $gp1 = GamePlayer::factory()->starter()->for($gameTeam)->fromPlayer($player)->create();

    $player2 = Player::factory()->for($team)->create(['jersey_number' => '9']);
    $gp2 = GamePlayer::factory()->fromPlayer($player2)->for($gameTeam)->inactive()->create();

    expect($gp1->is_starter)->toBeTrue()
        ->and($gp1->jersey_number_snapshot)->toBe('8')
        ->and($gp2->is_active)->toBeFalse()
        ->and($gp2->jersey_number_snapshot)->toBe('9');
});

test('master player from matching basketball team aligns cleanly and mismatched cross-team remains testable as negative fixture', function () {
    $teamA = BasketballTeam::factory()->create();
    $teamB = BasketballTeam::factory()->create();

    $playerA = Player::factory()->for($teamA)->create(['jersey_number' => '10']);
    $playerB = Player::factory()->for($teamB)->create(['jersey_number' => '20']);

    $gameTeamA = GameTeam::factory()->fromBasketballTeam($teamA)->create();

    $valid = GamePlayer::factory()->for($gameTeamA)->fromPlayer($playerA)->create();
    $mismatchedFixture = GamePlayer::factory()->for($gameTeamA)->fromPlayer($playerB)->create();

    expect($valid->player->basketball_team_id)->toBe($valid->gameTeam->basketball_team_id)
        ->and($mismatchedFixture->player->basketball_team_id)->not->toBe($mismatchedFixture->gameTeam->basketball_team_id);
});

test('all combinations of for() and fromPlayer() resolve game team and player snapshots consistently', function () {
    $team = BasketballTeam::factory()->create();
    $players = Player::factory()->count(4)->for($team)->create();
    $gameTeam = GameTeam::factory()->fromBasketballTeam($team)->create();

    $gp1 = GamePlayer::factory()->for($gameTeam)->fromPlayer($players[0])->create();
    $gp2 = GamePlayer::factory()->fromPlayer($players[1])->for($gameTeam)->create();
    $gp3 = GamePlayer::factory()->for($players[2])->for($gameTeam)->create();
    $gp4 = GamePlayer::factory()->for($gameTeam)->for($players[3])->create();

    foreach ([$gp1, $gp2, $gp3, $gp4] as $index => $gp) {
        expect($gp->game_team_id)->toBe($gameTeam->id)
            ->and($gp->player_id)->toBe($players[$index]->id)
            ->and($gp->player_name_snapshot)->toBe($players[$index]->name)
            ->and($gp->jersey_number_snapshot)->toBe($players[$index]->jersey_number);
    }

    expect(GameTeam::count())->toBe(1)
        ->and(Game::count())->toBe(1);
});

test('batch create with for game team does not create extra parent game teams or games', function () {
    $gameTeam = GameTeam::factory()->create();

    $players = GamePlayer::factory()
        ->count(3)
        ->for($gameTeam)
        ->create();

    expect($players)->toHaveCount(3)
        ->and(GameTeam::count())->toBe(1)
        ->and(Game::count())->toBe(1);
});

test('batch make with fromPlayer without for game team does not persist game players and creates one game team per instance', function () {
    $team = BasketballTeam::factory()->create();
    $player = Player::factory()->for($team)->create();

    $gamePlayers = GamePlayer::factory()
        ->count(3)
        ->fromPlayer($player)
        ->make();

    expect($gamePlayers)->toHaveCount(3)
        ->and(GamePlayer::count())->toBe(0)
        ->and(GameTeam::count())->toBe(3)
        ->and($gamePlayers->pluck('game_team_id')->unique())->toHaveCount(3);

    foreach ($gamePlayers as $gp) {
        expect($gp->exists)->toBeFalse()
            ->and($gp->player_id)->toBe($player->id)
            ->and($gp->gameTeam->basketball_team_id)->toBe($team->id);
    }
});

test('batch create with fromPlayer without for game team creates separate game teams for the same player across games', function () {
    $team = BasketballTeam::factory()->create();
    $player = Player::factory()->for($team)->create();

    $gamePlayers = GamePlayer::factory()
        ->count(3)
        ->fromPlayer($player)
        ->create();

    expect($gamePlayers)->toHaveCount(3)
        ->and(GamePlayer::count())->toBe(3)
        ->and(GameTeam::count())->toBe(3)
        ->and(Game::count())->toBe(3)
        ->and($gamePlayers->pluck('game_team_id')->unique())->toHaveCount(3);

    foreach ($gamePlayers as $gp) {
        expect($gp->player_id)->toBe($player->id)
            ->and($gp->jersey_number_snapshot)->toBe($player->jersey_number)
            ->and($gp->gameTeam->basketball_team_id)->toBe($team->id);
    }
});

test('for unsaved game team with make throws invalid argument exception without creating replacement game team', function () {
    $game = Game::factory()->create();
    $unsavedGameTeam = GameTeam::factory()->for($game)->make();

    expect(fn () => GamePlayer::factory()->for($unsavedGameTeam)->make())
        ->toThrow(InvalidArgumentException::class, 'GamePlayerFactory::for() requires a persisted GameTeam model with a valid id.');

    expect(GameTeam::count())->toBe(0)
        ->and(GamePlayer::count())->toBe(0);
});

test('for unsaved game team with create throws invalid argument exception without creating replacement game team', function () {
    $game = Game::factory()->create();
    $unsavedGameTeam = GameTeam::factory()->for($game)->make();

    expect(fn () => GamePlayer::factory()->for($unsavedGameTeam)->create())
        ->toThrow(InvalidArgumentException::class, 'GamePlayerFactory::for() requires a persisted GameTeam model with a valid id.');

    expect(GameTeam::count())->toBe(0)
        ->and(GamePlayer::count())->toBe(0);
});
