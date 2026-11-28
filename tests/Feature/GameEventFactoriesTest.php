<?php

use App\Enums\EventRole;
use App\Enums\EventType;
use App\Models\GameEvent;
use App\Models\GamePlay;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use Database\Factories\GamePeriodFactory;
use Database\Factories\GamePlayerFactory;
use Database\Factories\GamePlayFactory;
use Database\Factories\GameTeamFactory;
use Illuminate\Database\QueryException;

beforeEach(function () {
    GameTeamFactory::resetAllocations();
    GamePlayerFactory::resetAllocations();
    GamePeriodFactory::resetAllocations();
    GamePlayFactory::resetAllocations();
});

test('default make and create produce valid primary made event without extra events or teams', function () {
    $madeEvent = GameEvent::factory()->make();

    expect($madeEvent)->toBeInstanceOf(GameEvent::class)
        ->and($madeEvent->exists)->toBeFalse()
        ->and($madeEvent->play_id)->not->toBeNull()
        ->and($madeEvent->game_team_id)->toBeNull()
        ->and($madeEvent->game_player_id)->toBeNull()
        ->and($madeEvent->event_role)->toBe(EventRole::Primary)
        ->and($madeEvent->event_type)->toBe(EventType::Made)
        ->and($madeEvent->event_subtype)->toBe('Jump Shot')
        ->and($madeEvent->shot_value)->toBe(1)
        ->and($madeEvent->points_awarded)->toBe(1)
        ->and($madeEvent->result)->toBe('MADE')
        ->and($madeEvent->sequence_number)->toBe(1)
        ->and($madeEvent->created_at)->not->toBeNull()
        ->and($madeEvent->voided_at)->toBeNull()
        ->and(GameEvent::count())->toBe(0)
        ->and(GameTeam::count())->toBe(0)
        ->and(GamePlayer::count())->toBe(0);

    $persisted = GameEvent::factory()->create();
    $fresh = GameEvent::with('gamePlay')->find($persisted->id);

    expect($fresh)->not->toBeNull()
        ->and($fresh->gamePlay)->toBeInstanceOf(GamePlay::class)
        ->and($fresh->created_at)->not->toBeNull()
        ->and(GameEvent::count())->toBe(1);
});

test('for game team only preserves game team without creating game player', function () {
    $play = GamePlay::factory()->create();
    $team = GameTeam::factory()->for($play->game)->sideA()->create();

    $event = GameEvent::factory()->for($play)->for($team)->create();

    expect($event->game_team_id)->toBe($team->id)
        ->and($event->game_player_id)->toBeNull()
        ->and(GamePlayer::count())->toBe(0);
});

test('for game player without game team derives game_team_id from player', function () {
    $play = GamePlay::factory()->create();
    $team = GameTeam::factory()->for($play->game)->sideA()->create();
    $player = GamePlayer::factory()->for($team)->create();

    $event = GameEvent::factory()->for($play)->for($player)->create();

    expect($event->game_player_id)->toBe($player->id)
        ->and($event->game_team_id)->toBe($team->id);
});

test('for game team and game player preserves both including mismatched negative fixture', function () {
    $play = GamePlay::factory()->create();
    $teamA = GameTeam::factory()->for($play->game)->sideA()->create();
    $teamB = GameTeam::factory()->for($play->game)->sideB()->create();
    $playerFromB = GamePlayer::factory()->for($teamB)->create();

    $event = GameEvent::factory()
        ->for($play)
        ->for($teamA)
        ->for($playerFromB)
        ->create();

    expect($event->game_team_id)->toBe($teamA->id)
        ->and($event->game_player_id)->toBe($playerFromB->id);
});

test('for relatedGamePlayer links related player properly', function () {
    $play = GamePlay::factory()->create();
    $team = GameTeam::factory()->for($play->game)->sideA()->create();
    $scorer = GamePlayer::factory()->for($team)->create();
    $assister = GamePlayer::factory()->for($team)->create();

    $event = GameEvent::factory()
        ->for($play)
        ->for($scorer)
        ->for($assister, 'relatedGamePlayer')
        ->create();

    expect($event->related_game_player_id)->toBe($assister->id)
        ->and($event->relatedGamePlayer->id)->toBe($assister->id);
});

test('for unsaved parents throws invalid argument exception without creating replacements', function () {
    $unsavedPlay = GamePlay::factory()->make();
    $unsavedTeam = GameTeam::factory()->make();
    $unsavedPlayer = GamePlayer::factory()->make();

    expect(fn () => GameEvent::factory()->for($unsavedPlay)->make())
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => GameEvent::factory()->for($unsavedTeam)->create())
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => GameEvent::factory()->for($unsavedPlayer)->create())
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => GameEvent::factory()->for($unsavedPlayer, 'relatedGamePlayer')->create())
        ->toThrow(InvalidArgumentException::class);

    expect(GameEvent::count())->toBe(0);
});

test('for with factory instance works normally', function () {
    $event = GameEvent::factory()
        ->for(GamePlay::factory())
        ->create();

    expect($event->play_id)->not->toBeNull()
        ->and($event->gamePlay)->toBeInstanceOf(GamePlay::class);
});

test('primary states made, missed, foul, and turnover configure attributes consistently', function () {
    $play = GamePlay::factory()->create();

    $made2 = GameEvent::factory()->for($play)->made(2, 'Layup')->create();
    $missed1 = GameEvent::factory()->for($play)->missed(1, 'Hook Shot')->create();
    $foul = GameEvent::factory()->for($play)->foul('Offensive Foul')->create();
    $turnover = GameEvent::factory()->for($play)->turnover('Traveling')->create();

    expect($made2->event_role)->toBe(EventRole::Primary)
        ->and($made2->event_type)->toBe(EventType::Made)
        ->and($made2->event_subtype)->toBe('Layup')
        ->and($made2->shot_value)->toBe(2)
        ->and($made2->points_awarded)->toBe(2)
        ->and($made2->result)->toBe('MADE');

    expect($missed1->event_role)->toBe(EventRole::Primary)
        ->and($missed1->event_type)->toBe(EventType::Missed)
        ->and($missed1->event_subtype)->toBe('Hook Shot')
        ->and($missed1->shot_value)->toBe(1)
        ->and($missed1->points_awarded)->toBe(0)
        ->and($missed1->result)->toBe('MISSED');

    expect($foul->event_role)->toBe(EventRole::Primary)
        ->and($foul->event_type)->toBe(EventType::Foul)
        ->and($foul->event_subtype)->toBe('Offensive Foul')
        ->and($foul->shot_value)->toBeNull()
        ->and($foul->points_awarded)->toBe(0)
        ->and($foul->result)->toBeNull();

    expect($turnover->event_role)->toBe(EventRole::Primary)
        ->and($turnover->event_type)->toBe(EventType::Turnover)
        ->and($turnover->event_subtype)->toBe('Traveling')
        ->and($turnover->shot_value)->toBeNull()
        ->and($turnover->points_awarded)->toBe(0)
        ->and($turnover->result)->toBeNull();
});

test('related states all set event_type to null and correct roles', function () {
    $play = GamePlay::factory()->create();

    $assist = GameEvent::factory()->for($play)->assist()->create();
    $rebound = GameEvent::factory()->for($play)->rebound('Offensive Rebound')->create();
    $steal = GameEvent::factory()->for($play)->steal()->create();
    $foulDrawn = GameEvent::factory()->for($play)->foulDrawn()->create();
    $ftMade = GameEvent::factory()->for($play)->freeThrow(true)->create();
    $ftMissed = GameEvent::factory()->for($play)->freeThrow(false)->create();
    $other = GameEvent::factory()->for($play)->otherDetail()->create();

    foreach ([$assist, $rebound, $steal, $foulDrawn, $ftMade, $ftMissed, $other] as $event) {
        expect($event->event_type)->toBeNull();
    }

    expect($assist->event_role)->toBe(EventRole::Assist)
        ->and($rebound->event_role)->toBe(EventRole::Rebound)
        ->and($rebound->event_subtype)->toBe('Offensive Rebound')
        ->and($steal->event_role)->toBe(EventRole::Steal)
        ->and($foulDrawn->event_role)->toBe(EventRole::FoulDrawn)
        ->and($ftMade->event_role)->toBe(EventRole::FreeThrow)
        ->and($ftMade->points_awarded)->toBe(1)
        ->and($ftMade->result)->toBe('MADE')
        ->and($ftMissed->event_role)->toBe(EventRole::FreeThrow)
        ->and($ftMissed->points_awarded)->toBe(0)
        ->and($ftMissed->result)->toBe('MISSED')
        ->and($other->event_role)->toBe(EventRole::OtherDetail);
});

test('voided and active states work with default and explicit reason', function () {
    $play = GamePlay::factory()->create();

    $voidedDefault = GameEvent::factory()->for($play)->voided()->create();
    $voidedCustom = GameEvent::factory()->for($play)->voided('Incorrect shot value')->create();
    $active = GameEvent::factory()->for($play)->voided()->active()->create();

    expect($voidedDefault->isVoided())->toBeTrue()
        ->and($voidedDefault->voided_at)->not->toBeNull()
        ->and($voidedDefault->correction_reason)->toBe('Corrected by operator')
        ->and($voidedCustom->isVoided())->toBeTrue()
        ->and($voidedCustom->correction_reason)->toBe('Incorrect shot value')
        ->and($active->isVoided())->toBeFalse()
        ->and($active->voided_at)->toBeNull()
        ->and($active->correction_reason)->toBeNull();
});

test('withCoordinates accepts valid bounds 0 and 100 and database rejects out of range', function () {
    $play = GamePlay::factory()->create();

    $validMin = GameEvent::factory()->for($play)->withCoordinates(0, 0)->create();
    $validMax = GameEvent::factory()->for($play)->withCoordinates(100, 100)->create();

    expect($validMin->court_x)->toBe(0.0)
        ->and($validMin->court_y)->toBe(0.0)
        ->and($validMax->court_x)->toBe(100.0)
        ->and($validMax->court_y)->toBe(100.0);

    expect(fn () => GameEvent::factory()->for($play)->withCoordinates(-0.01, 50)->create())
        ->toThrow(QueryException::class);
    expect(fn () => GameEvent::factory()->for($play)->withCoordinates(50, 100.01)->create())
        ->toThrow(QueryException::class);
});

test('postgresql check constraints reject invalid role and type combinations', function () {
    $play = GamePlay::factory()->create();

    expect(fn () => GameEvent::factory()->for($play)->create([
        'event_role' => EventRole::Primary,
        'event_type' => null,
    ]))->toThrow(QueryException::class);

    expect(fn () => GameEvent::factory()->for($play)->create([
        'event_role' => EventRole::Assist,
        'event_type' => EventType::Made,
    ]))->toThrow(QueryException::class);
});

test('a single play can contain multiple primary events and multiple related events', function () {
    $play = GamePlay::factory()->create();

    GameEvent::factory()->for($play)->missed(1)->create(['sequence_number' => 1]);
    GameEvent::factory()->for($play)->rebound('Offensive Rebound')->create(['sequence_number' => 2]);
    GameEvent::factory()->for($play)->made(1, 'Putback')->create(['sequence_number' => 3]);
    GameEvent::factory()->for($play)->assist()->create(['sequence_number' => 4]);

    $freshPlay = GamePlay::with(['gameEvents', 'primaryEvents'])->find($play->id);

    expect($freshPlay->gameEvents)->toHaveCount(4)
        ->and($freshPlay->primaryEvents)->toHaveCount(2);
});
