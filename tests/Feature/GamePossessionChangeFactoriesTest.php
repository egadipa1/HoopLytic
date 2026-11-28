<?php

use App\Enums\PossessionChangeSource;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePeriod;
use App\Models\GamePlay;
use App\Models\GamePossessionChange;
use App\Models\GameTeam;
use App\Models\User;
use Database\Factories\GamePeriodFactory;
use Database\Factories\GamePlayFactory;
use Database\Factories\GameTeamFactory;

beforeEach(function () {
    GameTeamFactory::resetAllocations();
    GamePeriodFactory::resetAllocations();
    GamePlayFactory::resetAllocations();
});

test('default make and create produce valid automatic possession change without extra child records', function () {
    $made = GamePossessionChange::factory()->make();

    expect($made)->toBeInstanceOf(GamePossessionChange::class)
        ->and($made->exists)->toBeFalse()
        ->and($made->game_id)->not->toBeNull()
        ->and($made->play_id)->toBeNull()
        ->and($made->game_period_id)->toBeNull()
        ->and($made->clock_seconds)->toBeNull()
        ->and($made->from_game_team_id)->toBeNull()
        ->and($made->to_game_team_id)->toBeNull()
        ->and($made->change_source)->toBe(PossessionChangeSource::Automatic)
        ->and($made->reason)->toBeNull()
        ->and($made->created_by)->toBe($made->game->created_by)
        ->and($made->created_at)->not->toBeNull()
        ->and(GamePossessionChange::count())->toBe(0)
        ->and(GamePlay::count())->toBe(0)
        ->and(GamePeriod::count())->toBe(0)
        ->and(GameTeam::count())->toBe(0)
        ->and(GameEvent::count())->toBe(0);

    $persisted = GamePossessionChange::factory()->create();
    $fresh = GamePossessionChange::with('game')->find($persisted->id);

    expect($fresh)->not->toBeNull()
        ->and($fresh->game)->toBeInstanceOf(Game::class)
        ->and($fresh->created_by)->toBe($fresh->game->created_by)
        ->and($fresh->created_at)->not->toBeNull();
});

test('explicit null created_by override is preserved while omitted created_by defaults to game creator', function () {
    $game = Game::factory()->create();
    $otherUser = User::factory()->create();

    $defaulted = GamePossessionChange::factory()->for($game)->create();
    $explicitNull = GamePossessionChange::factory()->for($game)->create(['created_by' => null]);
    $explicitUserViaFor = GamePossessionChange::factory()->for($game)->for($otherUser, 'creator')->create();
    $explicitUserViaAttribute = GamePossessionChange::factory()->for($game)->create(['created_by' => $otherUser->id]);
    $explicitUserWithoutForGame = GamePossessionChange::factory()->create(['created_by' => $otherUser->id]);

    expect($defaulted->created_by)->toBe($game->created_by)
        ->and($explicitNull->created_by)->toBeNull()
        ->and($explicitUserViaFor->created_by)->toBe($otherUser->id)
        ->and($explicitUserViaAttribute->created_by)->toBe($otherUser->id)
        ->and($explicitUserWithoutForGame->created_by)->toBe($otherUser->id)
        ->and($explicitUserWithoutForGame->created_by)->not->toBe($explicitUserWithoutForGame->game->created_by);
});

test('for game play aligns game_id and game_period_id automatically when omitted', function () {
    $play = GamePlay::factory()->create();

    $change = GamePossessionChange::factory()->for($play)->create();

    expect($change->play_id)->toBe($play->id)
        ->and($change->game_id)->toBe($play->game_id)
        ->and($change->game_period_id)->toBe($play->game_period_id)
        ->and($change->created_by)->toBe($play->game->created_by);
});

test('for game period aligns game_id automatically when omitted', function () {
    $period = GamePeriod::factory()->create();

    $change = GamePossessionChange::factory()->for($period)->create();

    expect($change->game_period_id)->toBe($period->id)
        ->and($change->game_id)->toBe($period->game_id)
        ->and($change->play_id)->toBeNull();
});

test('explicit game, play, and period are preserved including cross-game negative fixture', function () {
    $game1 = Game::factory()->create();
    $game2 = Game::factory()->create();
    $period2 = GamePeriod::factory()->for($game2)->create();
    $play2 = GamePlay::factory()->for($game2)->for($period2)->create();

    $change = GamePossessionChange::factory()
        ->for($game1)
        ->for($play2)
        ->for($period2)
        ->create();

    expect($change->game_id)->toBe($game1->id)
        ->and($change->play_id)->toBe($play2->id)
        ->and($change->game_period_id)->toBe($period2->id);
});

test('fromTeam and toTeam link cleanly without mutating game possession', function () {
    $game = Game::factory()->create(['possession_game_team_id' => null]);
    $teamA = GameTeam::factory()->for($game)->sideA()->create();
    $teamB = GameTeam::factory()->for($game)->sideB()->create();

    $change = GamePossessionChange::factory()
        ->for($game)
        ->for($teamA, 'fromTeam')
        ->for($teamB, 'toTeam')
        ->create(['clock_seconds' => 450]);

    $freshGame = Game::find($game->id);

    expect($change->from_game_team_id)->toBe($teamA->id)
        ->and($change->to_game_team_id)->toBe($teamB->id)
        ->and($change->clock_seconds)->toBe(450)
        ->and($freshGame->possession_game_team_id)->toBeNull();
});

test('all four change source states work with default and custom reasons', function () {
    $game = Game::factory()->create();

    $auto = GamePossessionChange::factory()->for($game)->automatic('Turnover')->create();
    $manual = GamePossessionChange::factory()->for($game)->manual()->create();
    $initial = GamePossessionChange::factory()->for($game)->initial()->create();
    $periodRule = GamePossessionChange::factory()->for($game)->periodRule()->create();

    expect($auto->change_source)->toBe(PossessionChangeSource::Automatic)
        ->and($auto->reason)->toBe('Turnover')
        ->and($manual->change_source)->toBe(PossessionChangeSource::Manual)
        ->and($manual->reason)->toBe('Manual operator correction')
        ->and($initial->change_source)->toBe(PossessionChangeSource::Initial)
        ->and($initial->reason)->toBe('Initial possession')
        ->and($periodRule->change_source)->toBe(PossessionChangeSource::PeriodRule)
        ->and($periodRule->reason)->toBe('Period rule transition');
});

test('for unsaved parent models throws invalid argument exception without creating replacements', function () {
    $unsavedGame = Game::factory()->make();
    $unsavedPlay = GamePlay::factory()->make();
    $unsavedPeriod = GamePeriod::factory()->make();
    $unsavedTeam = GameTeam::factory()->make();
    $unsavedUser = User::factory()->make();

    expect(fn () => GamePossessionChange::factory()->for($unsavedGame)->make())
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => GamePossessionChange::factory()->for($unsavedPlay)->create())
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => GamePossessionChange::factory()->for($unsavedPeriod)->create())
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => GamePossessionChange::factory()->for($unsavedTeam, 'fromTeam')->create())
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => GamePossessionChange::factory()->for($unsavedTeam, 'toTeam')->create())
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => GamePossessionChange::factory()->for($unsavedUser, 'creator')->create())
        ->toThrow(InvalidArgumentException::class);

    expect(GamePossessionChange::count())->toBe(0);
});

test('for with factory instance works normally', function () {
    $change = GamePossessionChange::factory()
        ->for(Game::factory())
        ->create();

    expect($change->game_id)->not->toBeNull()
        ->and($change->game)->toBeInstanceOf(Game::class);
});

test('for game and for game play preserves cross-game ids and derives period from play', function () {
    $gameA = Game::factory()->create();
    $gameB = Game::factory()->create();
    $playFromB = GamePlay::factory()->for($gameB)->create();

    $change = GamePossessionChange::factory()
        ->for($gameA)
        ->for($playFromB)
        ->create();

    expect($change->game_id)->toBe($gameA->id)
        ->and($change->play_id)->toBe($playFromB->id)
        ->and($change->game_period_id)->toBe($playFromB->game_period_id);
});

test('for game and for game period preserves cross-game ids without replacing parents', function () {
    $gameA = Game::factory()->create();
    $gameB = Game::factory()->create();
    $periodFromB = GamePeriod::factory()->for($gameB)->create();

    $change = GamePossessionChange::factory()
        ->for($gameA)
        ->for($periodFromB)
        ->create();

    expect($change->game_id)->toBe($gameA->id)
        ->and($change->game_period_id)->toBe($periodFromB->id)
        ->and(Game::count())->toBe(2)
        ->and(GamePeriod::count())->toBe(1);
});

test('for game play and for game period preserves explicit cross-game period over plays period', function () {
    $gameA = Game::factory()->create();
    $gameB = Game::factory()->create();
    $playA = GamePlay::factory()->for($gameA)->create();
    $periodB = GamePeriod::factory()->for($gameB)->create();

    $change = GamePossessionChange::factory()
        ->for($playA)
        ->for($periodB)
        ->create();

    expect($change->game_id)->toBe($gameA->id)
        ->and($change->play_id)->toBe($playA->id)
        ->and($change->game_period_id)->toBe($periodB->id)
        ->and($change->game_period_id)->not->toBe($playA->game_period_id);
});

test('explicit game_id via state or attributes does not create a replacement game', function () {
    $game = Game::factory()->create();
    $countBefore = Game::count();

    $viaAttributes = GamePossessionChange::factory()->create(['game_id' => $game->id]);
    $viaState = GamePossessionChange::factory()->state(['game_id' => $game->id])->create();

    expect($viaAttributes->game_id)->toBe($game->id)
        ->and($viaState->game_id)->toBe($game->id)
        ->and(Game::count())->toBe($countBefore);
});
