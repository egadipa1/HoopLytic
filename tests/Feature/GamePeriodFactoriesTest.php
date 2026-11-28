<?php

use App\Enums\PeriodStatus;
use App\Enums\PeriodType;
use App\Models\Game;
use App\Models\GamePeriod;
use Database\Factories\GamePeriodFactory;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    GamePeriodFactory::resetAllocations();
});

test('default make produces valid regulation pending period without persisting', function () {
    $period = GamePeriod::factory()->make();

    expect($period)->toBeInstanceOf(GamePeriod::class)
        ->and($period->exists)->toBeFalse()
        ->and($period->game_id)->not->toBeNull()
        ->and($period->period_number)->toBe(1)
        ->and($period->period_type)->toBe(PeriodType::Regulation)
        ->and($period->duration_seconds)->toBe(600)
        ->and($period->status)->toBe(PeriodStatus::Pending)
        ->and($period->started_at)->toBeNull()
        ->and($period->ended_at)->toBeNull()
        ->and(GamePeriod::count())->toBe(0);
});

test('default create persists valid regulation pending period in postgresql', function () {
    $period = GamePeriod::factory()->create();

    $fresh = GamePeriod::find($period->id);

    expect($fresh)->not->toBeNull()
        ->and($fresh->game)->toBeInstanceOf(Game::class)
        ->and($fresh->period_number)->toBe(1)
        ->and($fresh->period_type)->toBe(PeriodType::Regulation)
        ->and($fresh->duration_seconds)->toBe(600)
        ->and($fresh->status)->toBe(PeriodStatus::Pending)
        ->and($fresh->started_at)->toBeNull()
        ->and($fresh->ended_at)->toBeNull();
});

test('batch make produces sequential period numbers without persisting', function () {
    $game = Game::factory()->create();

    $periods = GamePeriod::factory()
        ->count(3)
        ->for($game)
        ->make();

    expect($periods)->toHaveCount(3)
        ->and($periods->pluck('period_number')->all())->toBe([1, 2, 3])
        ->and(GamePeriod::count())->toBe(0)
        ->and(Game::count())->toBe(1);
});

test('batch create produces sequential period numbers', function () {
    $game = Game::factory()->create();

    $periods = GamePeriod::factory()
        ->count(3)
        ->for($game)
        ->create();

    expect($periods)->toHaveCount(3)
        ->and($periods->pluck('period_number')->all())->toBe([1, 2, 3])
        ->and(Game::count())->toBe(1);
});

test('sequential allocation accounts for existing periods in database', function () {
    $game = Game::factory()->create();

    GamePeriod::factory()->for($game)->create(['period_number' => 1]);
    GamePeriod::factory()->for($game)->create(['period_number' => 2]);

    $third = GamePeriod::factory()->for($game)->create();

    expect($third->period_number)->toBe(3);
});

test('explicit period number is preserved', function () {
    $game = Game::factory()->create();

    $period = GamePeriod::factory()
        ->for($game)
        ->create(['period_number' => 5]);

    expect($period->period_number)->toBe(5);
});

test('duplicate period number on same game throws overflow exception', function () {
    $game = Game::factory()->create();

    GamePeriod::factory()->for($game)->create(['period_number' => 1]);

    expect(fn () => GamePeriod::factory()->for($game)->create(['period_number' => 1]))
        ->toThrow(OverflowException::class, "Period number 1 is already allocated for game [ID: {$game->id}].");
});

test('duplicate period number in batch make throws overflow exception', function () {
    $game = Game::factory()->create();

    expect(fn () => GamePeriod::factory()->count(2)->for($game)->make(['period_number' => 1]))
        ->toThrow(OverflowException::class, "Period number 1 is already allocated for game [ID: {$game->id}].");
});

test('duplicate period inserted directly is rejected by database unique constraint', function () {
    $game = Game::factory()->create();

    GamePeriod::factory()->for($game)->create(['period_number' => 1]);

    expect(fn () => GamePeriod::create([
        'game_id' => $game->id,
        'period_number' => 1,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('two different games can have the same period number', function () {
    $game1 = Game::factory()->create();
    $game2 = Game::factory()->create();

    $period1 = GamePeriod::factory()->for($game1)->create();
    $period2 = GamePeriod::factory()->for($game2)->create();

    expect($period1->period_number)->toBe(1)
        ->and($period2->period_number)->toBe(1)
        ->and($period1->game_id)->toBe($game1->id)
        ->and($period2->game_id)->toBe($game2->id);
});

test('overtime selects next period number and does not mutate parent game attributes', function () {
    $game = Game::factory()->create([
        'current_period_number' => 1,
        'is_overtime' => false,
    ]);

    GamePeriod::factory()->for($game)->regulation()->ended()->create();
    $overtime = GamePeriod::factory()->for($game)->overtime()->live()->create();

    $freshGame = Game::find($game->id);

    expect($overtime->period_number)->toBe(2)
        ->and($overtime->period_type)->toBe(PeriodType::Overtime)
        ->and($overtime->isOvertime())->toBeTrue()
        ->and($freshGame->current_period_number)->toBe(1)
        ->and($freshGame->is_overtime)->toBeFalse();
});

test('regulation, pending, and live states work as expected', function () {
    $game = Game::factory()->create();

    $pending = GamePeriod::factory()->for($game)->regulation()->pending()->create();
    $live = GamePeriod::factory()->for($game)->overtime()->live()->create();

    expect($pending->period_type)->toBe(PeriodType::Regulation)
        ->and($pending->isRegulation())->toBeTrue()
        ->and($pending->status)->toBe(PeriodStatus::Pending)
        ->and($pending->started_at)->toBeNull()
        ->and($pending->ended_at)->toBeNull()
        ->and($live->period_type)->toBe(PeriodType::Overtime)
        ->and($live->status)->toBe(PeriodStatus::Live)
        ->and($live->isLive())->toBeTrue()
        ->and($live->started_at)->not->toBeNull()
        ->and($live->ended_at)->toBeNull();
});

test('ended state calculates started_at from ended_at minus duration_seconds even when duration is overridden', function () {
    $game = Game::factory()->create();

    $defaultEnded = GamePeriod::factory()->for($game)->ended()->create();
    $customDurationEnded = GamePeriod::factory()->for($game)->ended()->create(['duration_seconds' => 300]);

    expect($defaultEnded->status)->toBe(PeriodStatus::Ended)
        ->and($defaultEnded->started_at)->not->toBeNull()
        ->and($defaultEnded->ended_at)->not->toBeNull()
        ->and((int) $defaultEnded->started_at->diffInSeconds($defaultEnded->ended_at))->toBe(600)
        ->and((int) $customDurationEnded->started_at->diffInSeconds($customDurationEnded->ended_at))->toBe(300);
});

test('explicit timestamp overrides are preserved on live and ended states', function () {
    $game = Game::factory()->create();
    $customStart = now()->subHours(2)->startOfSecond();
    $customEnd = now()->subHour()->startOfSecond();

    $live = GamePeriod::factory()->for($game)->live()->create([
        'started_at' => $customStart,
    ]);

    $ended = GamePeriod::factory()->for($game)->ended()->create([
        'started_at' => $customStart,
        'ended_at' => $customEnd,
    ]);

    expect($live->started_at->equalTo($customStart))->toBeTrue()
        ->and($ended->started_at->equalTo($customStart))->toBeTrue()
        ->and($ended->ended_at->equalTo($customEnd))->toBeTrue();
});

test('for persisted game does not create replacement game', function () {
    $game = Game::factory()->create();

    $period = GamePeriod::factory()->for($game)->create();

    expect($period->game_id)->toBe($game->id)
        ->and(Game::count())->toBe(1);
});

test('for unsaved game with make throws invalid argument exception without creating replacement game', function () {
    $unsavedGame = Game::factory()->make();

    expect(fn () => GamePeriod::factory()->for($unsavedGame)->make())
        ->toThrow(InvalidArgumentException::class, 'GamePeriodFactory::for() requires a persisted Game model with a valid id.');

    expect(Game::count())->toBe(0)
        ->and(GamePeriod::count())->toBe(0);
});

test('for unsaved game with create throws invalid argument exception without creating replacement game', function () {
    $unsavedGame = Game::factory()->make();

    expect(fn () => GamePeriod::factory()->for($unsavedGame)->create())
        ->toThrow(InvalidArgumentException::class, 'GamePeriodFactory::for() requires a persisted Game model with a valid id.');

    expect(Game::count())->toBe(0)
        ->and(GamePeriod::count())->toBe(0);
});

test('integration with Game::currentPeriod resolves matching period accurately', function () {
    $game = Game::factory()->create(['current_period_number' => 2]);

    GamePeriod::factory()->for($game)->regulation()->ended()->create(['period_number' => 1]);
    $overtime = GamePeriod::factory()->for($game)->overtime()->live()->create(['period_number' => 2]);

    $freshGame = Game::with('currentPeriod')->find($game->id);

    expect($freshGame->currentPeriod)->not->toBeNull()
        ->and($freshGame->currentPeriod->id)->toBe($overtime->id)
        ->and($freshGame->currentPeriod->period_number)->toBe(2)
        ->and($freshGame->currentPeriod->isOvertime())->toBeTrue();
});
