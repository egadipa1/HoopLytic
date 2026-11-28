<?php

use App\Enums\GameStatus;
use App\Enums\PeriodStatus;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePeriod;
use App\Models\GamePlay;
use App\Models\User;
use Database\Factories\GamePeriodFactory;
use Database\Factories\GamePlayFactory;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    GamePeriodFactory::resetAllocations();
    GamePlayFactory::resetAllocations();
});

test('default make produces valid game play without persisting play or creating events', function () {
    $play = GamePlay::factory()->make();

    expect($play)->toBeInstanceOf(GamePlay::class)
        ->and($play->exists)->toBeFalse()
        ->and($play->game_id)->not->toBeNull()
        ->and($play->game_period_id)->not->toBeNull()
        ->and($play->sequence_number)->toBe(1)
        ->and($play->clock_seconds)->toBe(600)
        ->and($play->score_team_a_before)->toBe(0)
        ->and($play->score_team_b_before)->toBe(0)
        ->and($play->score_team_a_after)->toBe(0)
        ->and($play->score_team_b_after)->toBe(0)
        ->and($play->possession_before_game_team_id)->toBeNull()
        ->and($play->possession_after_game_team_id)->toBeNull()
        ->and($play->idempotency_key)->toBeNull()
        ->and($play->created_by)->toBe($play->game->created_by)
        ->and($play->created_at)->not->toBeNull()
        ->and($play->voided_at)->toBeNull()
        ->and($play->correction_reason)->toBeNull()
        ->and(GamePlay::count())->toBe(0)
        ->and(GameEvent::count())->toBe(0);
});

test('default create persists valid game play with aligned game, period, and creator', function () {
    $play = GamePlay::factory()->create();

    $fresh = GamePlay::with(['game', 'gamePeriod', 'creator'])->find($play->id);

    expect($fresh)->not->toBeNull()
        ->and($fresh->game)->toBeInstanceOf(Game::class)
        ->and($fresh->gamePeriod)->toBeInstanceOf(GamePeriod::class)
        ->and($fresh->gamePeriod->game_id)->toBe($fresh->game_id)
        ->and($fresh->created_by)->toBe($fresh->game->created_by)
        ->and($fresh->created_at)->not->toBeNull()
        ->and(GameEvent::count())->toBe(0);
});

test('explicit created_by override is preserved', function () {
    $gameOwner = User::factory()->create();
    $operator = User::factory()->create();
    $game = Game::factory()->for($gameOwner, 'creator')->create();

    $play = GamePlay::factory()
        ->for($game)
        ->create(['created_by' => $operator->id]);

    expect($play->created_by)->toBe($operator->id)
        ->and($play->created_by)->not->toBe($gameOwner->id);
});

test('for game without period creates a single shared period across batch', function () {
    $game = Game::factory()->create();

    $plays = GamePlay::factory()
        ->count(3)
        ->for($game)
        ->create();

    expect($plays)->toHaveCount(3)
        ->and(GamePeriod::where('game_id', $game->id)->count())->toBe(1)
        ->and($plays->pluck('game_period_id')->unique())->toHaveCount(1);
});

test('for game with current period uses the current period', function () {
    $game = Game::factory()->create(['current_period_number' => 2]);
    GamePeriod::factory()->for($game)->regulation()->ended()->create(['period_number' => 1]);
    $period2 = GamePeriod::factory()->for($game)->overtime()->live()->create(['period_number' => 2]);

    $play = GamePlay::factory()->for($game)->create();

    expect($play->game_period_id)->toBe($period2->id)
        ->and(GamePeriod::where('game_id', $game->id)->count())->toBe(2);
});

test('for game without matching current period falls back to latest period by period number', function () {
    $game = Game::factory()->create(['current_period_number' => 99]);
    GamePeriod::factory()->for($game)->create(['period_number' => 1]);
    $latest = GamePeriod::factory()->for($game)->create(['period_number' => 3]);

    $play = GamePlay::factory()->for($game)->create();

    expect($play->game_period_id)->toBe($latest->id)
        ->and(GamePeriod::where('game_id', $game->id)->count())->toBe(2);
});

test('for game period only derives game_id and does not create extra periods', function () {
    $game = Game::factory()->create();
    $period = GamePeriod::factory()->for($game)->create(['duration_seconds' => 420]);

    $play = GamePlay::factory()->for($period)->create();

    expect($play->game_period_id)->toBe($period->id)
        ->and($play->game_id)->toBe($game->id)
        ->and($play->created_by)->toBe($game->created_by)
        ->and($play->clock_seconds)->toBe(420)
        ->and(GamePeriod::count())->toBe(1)
        ->and(Game::count())->toBe(1);
});

test('explicit game and game period are preserved including cross-game negative fixture', function () {
    $game1 = Game::factory()->create();
    $game2 = Game::factory()->create();
    $periodFromGame2 = GamePeriod::factory()->for($game2)->create();

    $play = GamePlay::factory()
        ->for($game1)
        ->for($periodFromGame2)
        ->create();

    expect($play->game_id)->toBe($game1->id)
        ->and($play->game_period_id)->toBe($periodFromGame2->id);
});

test('for unsaved game or unsaved game period throws invalid argument exception without creating parent', function () {
    $unsavedGame = Game::factory()->make();
    $persistedGame = Game::factory()->create();
    $unsavedPeriod = GamePeriod::factory()->for($persistedGame)->make();

    expect(fn () => GamePlay::factory()->for($unsavedGame)->make())
        ->toThrow(InvalidArgumentException::class, 'GamePlayFactory::for() requires a persisted Game model with a valid id.');

    expect(fn () => GamePlay::factory()->for($unsavedPeriod)->create())
        ->toThrow(InvalidArgumentException::class, 'GamePlayFactory::for() requires a persisted GamePeriod model with a valid id.');

    expect(Game::count())->toBe(1)
        ->and(GamePeriod::count())->toBe(0)
        ->and(GamePlay::count())->toBe(0);
});

test('sequence number is allocated sequentially 1, 2, 3 per game for both batch make and create', function () {
    $game = Game::factory()->create();
    GamePeriod::factory()->for($game)->create();

    $madePlays = GamePlay::factory()->count(3)->for($game)->make();
    expect($madePlays->pluck('sequence_number')->all())->toBe([1, 2, 3])
        ->and(GamePlay::count())->toBe(0);

    GamePlayFactory::resetAllocations();

    $createdPlays = GamePlay::factory()->count(3)->for($game)->create();
    expect($createdPlays->pluck('sequence_number')->all())->toBe([1, 2, 3]);

    $fourthPlay = GamePlay::factory()->for($game)->create();
    expect($fourthPlay->sequence_number)->toBe(4);
});

test('different games have independent sequence allocations', function () {
    $game1 = Game::factory()->create();
    $game2 = Game::factory()->create();

    $play1 = GamePlay::factory()->for($game1)->create();
    $play2 = GamePlay::factory()->for($game2)->create();

    expect($play1->sequence_number)->toBe(1)
        ->and($play2->sequence_number)->toBe(1);
});

test('explicit sequence number is preserved and duplicates throw overflow exception', function () {
    $game = Game::factory()->create();

    $explicit = GamePlay::factory()->for($game)->create(['sequence_number' => 10]);
    expect($explicit->sequence_number)->toBe(10);

    expect(fn () => GamePlay::factory()->for($game)->create(['sequence_number' => 10]))
        ->toThrow(OverflowException::class, "Sequence number 10 is already allocated for game [ID: {$game->id}].");

    expect(fn () => GamePlay::factory()->count(2)->for($game)->make(['sequence_number' => 20]))
        ->toThrow(OverflowException::class, "Sequence number 20 is already allocated for game [ID: {$game->id}].");
});

test('duplicate sequence inserted directly is rejected by database unique constraint', function () {
    $game = Game::factory()->create();
    $period = GamePeriod::factory()->for($game)->create();

    GamePlay::factory()->for($game)->for($period)->create(['sequence_number' => 1]);

    expect(fn () => GamePlay::create([
        'game_id' => $game->id,
        'game_period_id' => $period->id,
        'sequence_number' => 1,
        'clock_seconds' => 600,
        'created_by' => $game->created_by,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('voided and active states work with default and explicit reason', function () {
    $game = Game::factory()->create();

    $voidedDefault = GamePlay::factory()->for($game)->voided()->create();
    $voidedCustom = GamePlay::factory()->for($game)->voided('Wrong player selected')->create();
    $active = GamePlay::factory()->for($game)->voided()->active()->create();

    expect($voidedDefault->isVoided())->toBeTrue()
        ->and($voidedDefault->voided_at)->not->toBeNull()
        ->and($voidedDefault->correction_reason)->toBe('Corrected by operator')
        ->and($voidedCustom->isVoided())->toBeTrue()
        ->and($voidedCustom->correction_reason)->toBe('Wrong player selected')
        ->and($active->isVoided())->toBeFalse()
        ->and($active->voided_at)->toBeNull()
        ->and($active->correction_reason)->toBeNull();
});

test('withIdempotencyKey generates uuid or uses explicit key', function () {
    $game = Game::factory()->create();

    $auto = GamePlay::factory()->for($game)->withIdempotencyKey()->create();
    $explicit = GamePlay::factory()->for($game)->withIdempotencyKey('custom-key-123')->create();

    expect($auto->idempotency_key)->not->toBeEmpty()
        ->and($explicit->idempotency_key)->toBe('custom-key-123');
});

test('clock seconds defaults to period duration and respects explicit override including zero', function () {
    $game = Game::factory()->create();
    $period = GamePeriod::factory()->for($game)->create(['duration_seconds' => 480]);

    $defaultClock = GamePlay::factory()->for($period)->create();
    $explicitClock = GamePlay::factory()->for($period)->create(['clock_seconds' => 0]);

    expect($defaultClock->clock_seconds)->toBe(480)
        ->and($explicitClock->clock_seconds)->toBe(0);
});

test('factory does not mutate parent game or game period state', function () {
    $game = Game::factory()->create([
        'status' => GameStatus::Live,
        'current_period_number' => 1,
        'clock_remaining_seconds' => 500,
    ]);
    $period = GamePeriod::factory()->for($game)->live()->create(['period_number' => 1]);

    GamePlay::factory()->for($game)->for($period)->create([
        'clock_seconds' => 300,
        'score_team_a_after' => 2,
    ]);

    $freshGame = Game::find($game->id);
    $freshPeriod = GamePeriod::find($period->id);

    expect($freshGame->status)->toBe(GameStatus::Live)
        ->and($freshGame->current_period_number)->toBe(1)
        ->and($freshGame->clock_remaining_seconds)->toBe(500)
        ->and($freshPeriod->status)->toBe(PeriodStatus::Live);
});
