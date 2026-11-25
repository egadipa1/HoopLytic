<?php

use App\Models\BasketballTeam;
use App\Models\Official;
use App\Models\Player;
use App\Models\User;
use Database\Factories\PlayerFactory;

beforeEach(function () {
    PlayerFactory::resetAllocations();
});

test('user factory produces a valid user', function () {
    $user = User::factory()->create();

    expect($user)->toBeInstanceOf(User::class)
        ->and($user->id)->toBeGreaterThan(0)
        ->and($user->email)->not->toBeEmpty()
        ->and($user->name)->not->toBeEmpty();
});

test('basketball team factory creates team with valid owner user', function () {
    $team = BasketballTeam::factory()->create();

    expect($team)->toBeInstanceOf(BasketballTeam::class)
        ->and($team->id)->toBeGreaterThan(0)
        ->and($team->user)->toBeInstanceOf(User::class)
        ->and($team->user_id)->toBe($team->user->id)
        ->and($team->name)->not->toBeEmpty()
        ->and($team->short_name)->not->toBeEmpty()
        ->and($team->primary_color)->not->toBeEmpty();
});

test('a single user can own multiple basketball teams via factory', function () {
    $user = User::factory()->create();

    $teams = BasketballTeam::factory()
        ->count(3)
        ->for($user)
        ->create();

    expect($teams)->toHaveCount(3)
        ->and($user->basketballTeams)->toHaveCount(3);

    foreach ($teams as $team) {
        expect($team->user_id)->toBe($user->id);
    }
});

test('player factory creates player with valid basketball team', function () {
    $player = Player::factory()->create();

    expect($player)->toBeInstanceOf(Player::class)
        ->and($player->id)->toBeGreaterThan(0)
        ->and($player->basketballTeam)->toBeInstanceOf(BasketballTeam::class)
        ->and($player->basketball_team_id)->toBe($player->basketballTeam->id)
        ->and($player->jersey_number)->not->toBeEmpty()
        ->and($player->name)->not->toBeEmpty();
});

test('player factory count 10 create with same basketball team produces distinct jersey numbers', function () {
    $team = BasketballTeam::factory()->create();

    $players = Player::factory()
        ->count(10)
        ->for($team)
        ->create();

    expect($players)->toHaveCount(10);

    foreach ($players as $player) {
        expect($player->basketball_team_id)->toBe($team->id);
    }

    $jerseyNumbers = $players->pluck('jersey_number')->all();
    expect(count($jerseyNumbers))->toBe(count(array_unique($jerseyNumbers)));
});

test('player factory count 10 make with same basketball team produces distinct jersey numbers in memory', function () {
    $team = BasketballTeam::factory()->create();

    $players = Player::factory()
        ->count(10)
        ->for($team)
        ->make();

    expect($players)->toHaveCount(10);

    foreach ($players as $player) {
        expect($player->basketball_team_id)->toBe($team->id);
    }

    $jerseyNumbers = $players->pluck('jersey_number')->all();
    expect(count($jerseyNumbers))->toBe(10)
        ->and(count($jerseyNumbers))->toBe(count(array_unique($jerseyNumbers)));
});

test('sequentially creating multiple players on the same team produces unique jersey numbers', function () {
    $team = BasketballTeam::factory()->create();

    $player1 = Player::factory()->for($team)->create();
    $player2 = Player::factory()->for($team)->create();
    $player3 = Player::factory()->for($team)->create();

    expect($player1->jersey_number)->not->toBe($player2->jersey_number)
        ->and($player2->jersey_number)->not->toBe($player3->jersey_number)
        ->and($player1->jersey_number)->not->toBe($player3->jersey_number);
});

test('players on two different teams can have the same jersey number', function () {
    $teamA = BasketballTeam::factory()->create();
    $teamB = BasketballTeam::factory()->create();

    $playerA = Player::factory()->for($teamA)->create(['jersey_number' => '23']);
    $playerB = Player::factory()->for($teamB)->create(['jersey_number' => '23']);

    expect($playerA->jersey_number)->toBe('23')
        ->and($playerB->jersey_number)->toBe('23')
        ->and($playerA->basketball_team_id)->toBe($teamA->id)
        ->and($playerB->basketball_team_id)->toBe($teamB->id);
});

test('player factory supports captain and non-captain states', function () {
    $team = BasketballTeam::factory()->create();

    $captain = Player::factory()
        ->for($team)
        ->captain()
        ->create();

    $nonCaptain = Player::factory()
        ->for($team)
        ->nonCaptain()
        ->create();

    expect($captain->is_captain)->toBeTrue()
        ->and($nonCaptain->is_captain)->toBeFalse();
});

test('player soft delete allows another player on the same team to reuse the jersey number', function () {
    $team = BasketballTeam::factory()->create();

    $player1 = Player::factory()
        ->for($team)
        ->create(['jersey_number' => '15']);

    expect($player1->jersey_number)->toBe('15');

    // Soft delete player 1
    $player1->delete();
    expect($player1->trashed())->toBeTrue();

    // Creating another player with jersey #15 on the same team must succeed
    $player2 = Player::factory()
        ->for($team)
        ->create(['jersey_number' => '15']);

    expect($player2->jersey_number)->toBe('15')
        ->and($player2->id)->not->toBe($player1->id);
});

test('player factory throws clear overflow exception when all jersey numbers 0-99 are exhausted on a team', function () {
    $team = BasketballTeam::factory()->create();

    // Create 100 players to consume all jersey numbers (0 through 99)
    Player::factory()
        ->count(100)
        ->for($team)
        ->create();

    expect(Player::where('basketball_team_id', $team->id)->count())->toBe(100);

    // Attempting to create the 101st player must throw OverflowException
    expect(fn () => Player::factory()->for($team)->create())
        ->toThrow(OverflowException::class, "No available jersey numbers (0-99) left for basketball team [ID: {$team->id}].");
});

test('official factory creates official with valid owner user', function () {
    $official = Official::factory()->create();

    expect($official)->toBeInstanceOf(Official::class)
        ->and($official->id)->toBeGreaterThan(0)
        ->and($official->user)->toBeInstanceOf(User::class)
        ->and($official->user_id)->toBe($official->user->id)
        ->and($official->first_name)->not->toBeEmpty()
        ->and($official->name)->not->toBeEmpty();
});

test('factories persist data with valid foreign keys and values in postgresql', function () {
    $user = User::factory()->create();
    $team = BasketballTeam::factory()->for($user)->create();
    $player = Player::factory()->for($team)->captain()->create();
    $official = Official::factory()->for($user)->create();

    // Refresh from PostgreSQL database
    $freshTeam = BasketballTeam::find($team->id);
    $freshPlayer = Player::find($player->id);
    $freshOfficial = Official::find($official->id);

    expect($freshTeam->user_id)->toBe($user->id)
        ->and($freshPlayer->basketball_team_id)->toBe($team->id)
        ->and($freshOfficial->user_id)->toBe($user->id);
});
