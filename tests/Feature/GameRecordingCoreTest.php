<?php

use App\Actions\RecordGamePlay;
use App\Actions\UpdateGamePlay;
use App\Actions\VoidGamePlay;
use App\Enums\EventRole;
use App\Enums\EventType;
use App\Enums\PossessionChangeSource;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePeriod;
use App\Models\GamePlay;
use App\Models\GamePlayer;
use App\Models\GamePossessionChange;
use App\Models\GameTeam;
use App\Services\PossessionService;
use App\Services\StatisticsService;
use Database\Factories\GamePeriodFactory;
use Database\Factories\GamePlayerFactory;
use Database\Factories\GamePlayFactory;
use Database\Factories\GameTeamFactory;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    GameTeamFactory::resetAllocations();
    GamePlayerFactory::resetAllocations();
    GamePeriodFactory::resetAllocations();
    GamePlayFactory::resetAllocations();
});

function setupLiveGameFixture(): array
{
    $game = Game::factory()->live()->create(['clock_remaining_seconds' => 540]);
    $period = GamePeriod::factory()->for($game)->live()->create(['period_number' => 1, 'duration_seconds' => 600]);
    $teamA = GameTeam::factory()->for($game)->sideA()->create(['team_name_snapshot' => 'Team Alpha']);
    $teamB = GameTeam::factory()->for($game)->sideB()->create(['team_name_snapshot' => 'Team Beta']);

    $playerA1 = GamePlayer::factory()->for($teamA)->create(['jersey_number_snapshot' => '1']);
    $playerA2 = GamePlayer::factory()->for($teamA)->create(['jersey_number_snapshot' => '2']);
    $playerB1 = GamePlayer::factory()->for($teamB)->create(['jersey_number_snapshot' => '10']);
    $playerB2 = GamePlayer::factory()->for($teamB)->create(['jersey_number_snapshot' => '11']);

    app(PossessionService::class)->setInitialPossession($game, $teamA, $game->created_by, 'Tip-off');
    $game->refresh();

    return [$game, $period, $teamA, $teamB, $playerA1, $playerA2, $playerB1, $playerB2];
}

test('records single primary event, updates score and possession, and increments sequence', function () {
    [$game, $period, $teamA, $teamB, $playerA1] = setupLiveGameFixture();

    $recordAction = app(RecordGamePlay::class);

    $play1 = $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'clock_seconds' => 530,
        'events' => [
            [
                'event_role' => EventRole::Primary,
                'event_type' => EventType::Made,
                'event_subtype' => 'Jump Shot',
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA1->id,
                'shot_value' => 2,
                'court_x' => 80.5,
                'court_y' => 25.0,
            ],
        ],
    ]);

    expect($play1->sequence_number)->toBe(1)
        ->and($play1->score_team_a_before)->toBe(0)
        ->and($play1->score_team_a_after)->toBe(2)
        ->and($play1->possession_before_game_team_id)->toBe($teamA->id)
        ->and($play1->possession_after_game_team_id)->toBe($teamB->id)
        ->and($play1->gameEvents)->toHaveCount(1)
        ->and($teamA->fresh()->final_score)->toBe(2)
        ->and($game->fresh()->possession_game_team_id)->toBe($teamB->id);
});

test('records primary event with related events and multi-event play without duplicate possession changes', function () {
    [$game, $period, $teamA, $teamB, $playerA1, $playerA2, $playerB1] = setupLiveGameFixture();
    $recordAction = app(RecordGamePlay::class);

    // Multi-event play: A1 misses 1P -> A2 offensive rebound -> A2 putback 1P MADE + A1 assist
    $play1 = $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            [
                'event_role' => EventRole::Primary,
                'event_type' => EventType::Missed,
                'event_subtype' => 'Jump Shot',
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA1->id,
                'shot_value' => 1,
            ],
            [
                'event_role' => EventRole::Rebound,
                'event_subtype' => 'Offensive Rebound',
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA2->id,
            ],
            [
                'event_role' => EventRole::Primary,
                'event_type' => EventType::Made,
                'event_subtype' => 'Layup',
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA2->id,
                'shot_value' => 1,
            ],
            [
                'event_role' => EventRole::Assist,
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA1->id,
            ],
        ],
    ]);

    expect($play1->gameEvents)->toHaveCount(4)
        ->and($game->fresh()->possession_game_team_id)->toBe($teamB->id)
        ->and(GamePossessionChange::where('play_id', $play1->id)->count())->toBe(1);

    // Turnover by B1 + Steal by A1 -> only 1 possession change back to A
    $play2 = $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            [
                'event_role' => EventRole::Primary,
                'event_type' => EventType::Turnover,
                'event_subtype' => 'Bad Pass',
                'game_team_id' => $teamB->id,
                'game_player_id' => $playerB1->id,
            ],
            [
                'event_role' => EventRole::Steal,
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA1->id,
            ],
        ],
    ]);

    expect($play2->sequence_number)->toBe(2)
        ->and($game->fresh()->possession_game_team_id)->toBe($teamA->id)
        ->and(GamePossessionChange::where('play_id', $play2->id)->count())->toBe(1);

    // Timeout recorded via OtherDetail TIMEOUT
    $play3 = $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            [
                'event_role' => EventRole::OtherDetail,
                'event_subtype' => 'TIMEOUT',
                'game_team_id' => $teamA->id,
            ],
        ],
    ]);

    expect($play3->sequence_number)->toBe(3)
        ->and($play3->gameEvents->first()->event_subtype)->toBe('TIMEOUT')
        ->and($play3->gameEvents->first()->event_type)->toBeNull();
});

test('idempotency key returns existing play without duplicating records or stats', function () {
    [$game, $period, $teamA, $teamB, $playerA1] = setupLiveGameFixture();
    $recordAction = app(RecordGamePlay::class);

    $payload = [
        'game_period_id' => $period->id,
        'idempotency_key' => 'req-play-001',
        'events' => [
            [
                'event_role' => EventRole::Primary,
                'event_type' => EventType::Made,
                'event_subtype' => 'Layup',
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA1->id,
                'shot_value' => 1,
            ],
        ],
    ];

    $first = $recordAction->execute($game, $payload);
    $second = $recordAction->execute($game, $payload);

    expect($second->id)->toBe($first->id)
        ->and(GamePlay::where('game_id', $game->id)->count())->toBe(1)
        ->and(GameEvent::count())->toBe(1)
        ->and($teamA->fresh()->final_score)->toBe(1);

    // Using the same idempotency key on another game fails
    [$otherGame, $otherPeriod, $otherTeamA, , $otherPlayerA1] = setupLiveGameFixture();

    expect(fn () => $recordAction->execute($otherGame, [
        'game_period_id' => $otherPeriod->id,
        'idempotency_key' => 'req-play-001',
        'events' => [
            [
                'event_role' => EventRole::Primary,
                'event_type' => EventType::Made,
                'game_team_id' => $otherTeamA->id,
                'game_player_id' => $otherPlayerA1->id,
                'shot_value' => 1,
            ],
        ],
    ]))->toThrow(ValidationException::class);
});

test('record play validates game status, period, team, player, and rolls back on failure', function () {
    [$game, $period, $teamA, $teamB, $playerA1, , $playerB1] = setupLiveGameFixture();
    [$otherGame, $otherPeriod, $otherTeamA, , $otherPlayerA1] = setupLiveGameFixture();
    $recordAction = app(RecordGamePlay::class);

    // Cross-game period
    expect(fn () => $recordAction->execute($game, [
        'game_period_id' => $otherPeriod->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $teamA->id, 'game_player_id' => $playerA1->id, 'shot_value' => 1],
        ],
    ]))->toThrow(ValidationException::class);

    // Cross-game team
    expect(fn () => $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $otherTeamA->id, 'shot_value' => 1],
        ],
    ]))->toThrow(ValidationException::class);

    // Player from Team B attributed to Team A
    expect(fn () => $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $teamA->id, 'game_player_id' => $playerB1->id, 'shot_value' => 1],
        ],
    ]))->toThrow(ValidationException::class);

    // Finished game rejects recording
    $finishedGame = Game::factory()->finished()->create();
    $finishedPeriod = GamePeriod::factory()->for($finishedGame)->create();
    $finishedTeam = GameTeam::factory()->for($finishedGame)->sideA()->create();

    expect(fn () => $recordAction->execute($finishedGame, [
        'game_period_id' => $finishedPeriod->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $finishedTeam->id, 'shot_value' => 1],
        ],
    ]))->toThrow(ValidationException::class);

    // Ensure transaction rolled back cleanly (zero plays/events created)
    expect(GamePlay::where('game_id', $game->id)->count())->toBe(0)
        ->and(GameEvent::count())->toBe(0);
});

test('update game play atomically replaces events, updates possession, and updates statistics without double counting', function () {
    [$game, $period, $teamA, $teamB, $playerA1, $playerA2, $playerB1] = setupLiveGameFixture();
    $recordAction = app(RecordGamePlay::class);
    $updateAction = app(UpdateGamePlay::class);
    $statsService = app(StatisticsService::class);

    // Record 1P made by A1 with assist A2 -> possession moves to B
    $play = $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            [
                'event_role' => EventRole::Primary,
                'event_type' => EventType::Made,
                'event_subtype' => 'Layup',
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA1->id,
                'shot_value' => 1,
            ],
            [
                'event_role' => EventRole::Assist,
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA2->id,
            ],
        ],
    ]);

    expect($statsService->getPlayerStats($game, $playerA1)['pts'])->toBe(1)
        ->and($statsService->getPlayerStats($game, $playerA2)['ast'])->toBe(1)
        ->and($game->fresh()->possession_game_team_id)->toBe($teamB->id);

    // Update to 2P made by A2 without assist
    $updated = $updateAction->execute($game, $play, [
        'correction_reason' => 'Wrong scorer and shot value',
        'events' => [
            [
                'event_role' => EventRole::Primary,
                'event_type' => EventType::Made,
                'event_subtype' => 'Jump Shot',
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA2->id,
                'shot_value' => 2,
            ],
        ],
    ]);

    expect($updated->id)->toBe($play->id)
        ->and($updated->correction_reason)->toBe('Wrong scorer and shot value')
        ->and($updated->gameEvents()->active()->count())->toBe(1)
        ->and($updated->gameEvents()->whereNotNull('voided_at')->count())->toBe(2)
        ->and(GameEvent::where('play_id', $play->id)->count())->toBe(3)
        ->and($teamA->fresh()->final_score)->toBe(2)
        ->and($statsService->getPlayerStats($game, $playerA1)['pts'])->toBe(0)
        ->and($statsService->getPlayerStats($game, $playerA1)['fgm'])->toBe(0)
        ->and($statsService->getPlayerStats($game, $playerA2)['pts'])->toBe(2)
        ->and($statsService->getPlayerStats($game, $playerA2)['ast'])->toBe(0)
        ->and($statsService->getPlayerStats($game, $playerA2)['two_pm'])->toBe(1);

    // Cross-game update is rejected
    [$otherGame] = setupLiveGameFixture();
    expect(fn () => $updateAction->execute($otherGame, $play, [
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'shot_value' => 1],
        ],
    ]))->toThrow(ValidationException::class);
});

test('void game play soft-voids play and events, preserves audit trail, reverts possession, and excludes from stats', function () {
    [$game, $period, $teamA, $teamB, $playerA1, $playerA2] = setupLiveGameFixture();
    $recordAction = app(RecordGamePlay::class);
    $voidAction = app(VoidGamePlay::class);
    $statsService = app(StatisticsService::class);

    $play = $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            [
                'event_role' => EventRole::Primary,
                'event_type' => EventType::Made,
                'event_subtype' => 'Jump Shot',
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA1->id,
                'shot_value' => 2,
            ],
            [
                'event_role' => EventRole::Assist,
                'game_team_id' => $teamA->id,
                'game_player_id' => $playerA2->id,
            ],
        ],
    ]);

    expect($game->fresh()->possession_game_team_id)->toBe($teamB->id)
        ->and($teamA->fresh()->final_score)->toBe(2);

    $voided = $voidAction->execute($game, $play, 'Accidental entry');

    expect($voided->isVoided())->toBeTrue()
        ->and($voided->correction_reason)->toBe('Accidental entry')
        ->and($voided->gameEvents->every(fn (GameEvent $e): bool => $e->isVoided() && $e->correction_reason === 'Accidental entry'))->toBeTrue()
        ->and(GamePlay::whereKey($play->id)->exists())->toBeTrue()
        ->and(GameEvent::where('play_id', $play->id)->count())->toBe(2)
        ->and($teamA->fresh()->final_score)->toBe(0)
        ->and($game->fresh()->possession_game_team_id)->toBe($teamA->id)
        ->and($statsService->getPlayerStats($game, $playerA1)['pts'])->toBe(0)
        ->and($statsService->getPlayerStats($game, $playerA2)['ast'])->toBe(0);
});

test('possession service handles deterministic, ambiguous, manual, and non-duplicate transitions', function () {
    [$game, $period, $teamA, $teamB, $playerA1, , $playerB1] = setupLiveGameFixture();
    $recordAction = app(RecordGamePlay::class);
    $possessionService = app(PossessionService::class);

    // 1. Personal Foul -> does NOT auto-change possession (stays Team A)
    $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Foul, 'event_subtype' => 'Personal Foul', 'game_team_id' => $teamB->id, 'game_player_id' => $playerB1->id],
        ],
    ]);
    expect($game->fresh()->possession_game_team_id)->toBe($teamA->id);

    // 2. Technical Foul + Free Throws -> ambiguous, does NOT auto-change possession
    $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Foul, 'event_subtype' => 'Technical Foul', 'game_team_id' => $teamB->id, 'game_player_id' => $playerB1->id],
            ['event_role' => EventRole::FreeThrow, 'event_subtype' => 'Free Throw Made', 'game_team_id' => $teamA->id, 'game_player_id' => $playerA1->id, 'shot_value' => 1, 'result' => 'MADE'],
        ],
    ]);
    expect($game->fresh()->possession_game_team_id)->toBe($teamA->id);

    // 3. Offensive Rebound -> stays Team A without creating a duplicate GamePossessionChange
    $countBeforeOreb = GamePossessionChange::where('game_id', $game->id)->count();
    $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Missed, 'game_team_id' => $teamA->id, 'game_player_id' => $playerA1->id, 'shot_value' => 1],
            ['event_role' => EventRole::Rebound, 'event_subtype' => 'Offensive Rebound', 'game_team_id' => $teamA->id, 'game_player_id' => $playerA1->id],
        ],
    ]);
    expect($game->fresh()->possession_game_team_id)->toBe($teamA->id)
        ->and(GamePossessionChange::where('game_id', $game->id)->count())->toBe($countBeforeOreb);

    // 4. Defensive Rebound by B -> switches to Team B
    $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Missed, 'game_team_id' => $teamA->id, 'game_player_id' => $playerA1->id, 'shot_value' => 1],
            ['event_role' => EventRole::Rebound, 'event_subtype' => 'Defensive Rebound', 'game_team_id' => $teamB->id, 'game_player_id' => $playerB1->id],
        ],
    ]);
    expect($game->fresh()->possession_game_team_id)->toBe($teamB->id);

    // 5. Offensive Foul by B -> switches to Team A, counts as PF & Team Foul, NOT TO
    $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Foul, 'event_subtype' => 'Offensive Foul', 'game_team_id' => $teamB->id, 'game_player_id' => $playerB1->id],
        ],
    ]);
    expect($game->fresh()->possession_game_team_id)->toBe($teamA->id);

    $statsService = app(StatisticsService::class);
    $teamBStats = $statsService->getTeamStats($game, $teamB);
    expect($teamBStats['pf'])->toBe(3) // Personal + Technical + Offensive
        ->and($teamBStats['team_fouls'])->toBe(2) // Personal + Offensive (Technical excluded)
        ->and($teamBStats['to'])->toBe(0);

    // 6. Manual correction -> same team is no-op, different team logs MANUAL
    $noOp = $possessionService->setManualPossession($game->fresh(), $teamA, $game->created_by);
    expect($noOp)->toBeNull();

    $manual = $possessionService->setManualPossession($game->fresh(), $teamB, $game->created_by, 'Operator arrow correction', $period, 420);
    expect($manual)->not->toBeNull()
        ->and($manual->change_source)->toBe(PossessionChangeSource::Manual)
        ->and($manual->reason)->toBe('Operator arrow correction')
        ->and($game->fresh()->possession_game_team_id)->toBe($teamB->id);
});

test('possession timeline remains consistent when middle or earlier plays are updated or voided while preserving manual history', function () {
    [$game, $period, $teamA, $teamB, $playerA1, , $playerB1] = setupLiveGameFixture();
    $recordAction = app(RecordGamePlay::class);
    $updateAction = app(UpdateGamePlay::class);
    $voidAction = app(VoidGamePlay::class);
    $possessionService = app(PossessionService::class);

    // Play 1 (A -> B): Team A scores 1P
    $play1 = $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $teamA->id, 'game_player_id' => $playerA1->id, 'shot_value' => 1],
        ],
    ]);

    // Play 2 (B -> A): Team B commits turnover
    $play2 = $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Turnover, 'game_team_id' => $teamB->id, 'game_player_id' => $playerB1->id],
        ],
    ]);

    // Manual correction to Team B (must never be deleted)
    $manual = $possessionService->setManualPossession($game->fresh(), $teamB, $game->created_by, 'Manual override', $period, 500);
    expect($manual)->not->toBeNull();

    // Play 3 (B -> A): Team B scores 2P
    $play3 = $recordAction->execute($game, [
        'game_period_id' => $period->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $teamB->id, 'game_player_id' => $playerB1->id, 'shot_value' => 2],
        ],
    ]);

    expect($game->fresh()->possession_game_team_id)->toBe($teamA->id);

    // Update Play 1 so it no longer changes possession (Personal Foul by B -> stays A)
    $updateAction->execute($game, $play1, [
        'correction_reason' => 'Changed to foul',
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Foul, 'event_subtype' => 'Personal Foul', 'game_team_id' => $teamB->id, 'game_player_id' => $playerB1->id],
        ],
    ]);

    // Play 1 no longer has an AUTOMATIC change; Play 2 (Turnover by B -> A) is now no-op since possession is already A;
    // Manual correction (-> B) is preserved; Play 3 (Made by B -> A) stays consistent.
    expect(GamePossessionChange::where('play_id', $play1->id)->count())->toBe(0)
        ->and(GamePossessionChange::where('play_id', $play2->id)->count())->toBe(0)
        ->and(GamePossessionChange::whereKey($manual->id)->exists())->toBeTrue()
        ->and($play2->fresh()->possession_before_game_team_id)->toBe($teamA->id)
        ->and($play2->fresh()->possession_after_game_team_id)->toBe($teamA->id)
        ->and($play3->fresh()->possession_before_game_team_id)->toBe($teamB->id)
        ->and($play3->fresh()->possession_after_game_team_id)->toBe($teamA->id)
        ->and($game->fresh()->possession_game_team_id)->toBe($teamA->id);

    // Void Play 3 in the sequence -> possession reverts to Manual override (Team B)
    $voidAction->execute($game, $play3, 'Voided final basket');

    expect($game->fresh()->possession_game_team_id)->toBe($teamB->id)
        ->and(GamePossessionChange::whereKey($manual->id)->exists())->toBeTrue()
        ->and(GamePossessionChange::where('play_id', $play3->id)->count())->toBe(0);
});
