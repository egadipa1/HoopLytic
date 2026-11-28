<?php

use App\Actions\EndGame;
use App\Actions\EndGamePeriod;
use App\Actions\PauseGame;
use App\Actions\RecordGamePlay;
use App\Actions\ResumeGame;
use App\Actions\StartGame;
use App\Actions\StartNextPeriod;
use App\Enums\EventRole;
use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Enums\PeriodStatus;
use App\Enums\PeriodType;
use App\Enums\PossessionChangeSource;
use App\Models\Game;
use App\Models\GamePeriod;
use App\Models\GamePlayer;
use App\Models\GamePossessionChange;
use App\Models\GameTeam;
use App\Models\User;
use App\Services\GameClockService;
use App\Services\GameOutcomeService;
use Database\Factories\GamePeriodFactory;
use Database\Factories\GamePlayerFactory;
use Database\Factories\GamePlayFactory;
use Database\Factories\GameTeamFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    GameTeamFactory::resetAllocations();
    GamePlayerFactory::resetAllocations();
    GamePeriodFactory::resetAllocations();
    GamePlayFactory::resetAllocations();
});

function createReadyGameFixture(): array
{
    $game = Game::factory()->ready()->create([
        'periods_count' => 1,
        'period_duration_seconds' => 600,
        'clock_remaining_seconds' => 600,
        'target_score' => 21,
        'overtime_target_points' => 2,
    ]);

    $period1 = GamePeriod::factory()->for($game)->pending()->create([
        'period_number' => 1,
        'period_type' => PeriodType::Regulation,
        'duration_seconds' => 600,
    ]);

    $teamA = GameTeam::factory()->for($game)->sideA()->create(['team_name_snapshot' => 'Team Alpha']);
    $teamB = GameTeam::factory()->for($game)->sideB()->create(['team_name_snapshot' => 'Team Beta']);
    $playerA = GamePlayer::factory()->for($teamA)->create();
    $playerB = GamePlayer::factory()->for($teamB)->create();

    return [$game, $period1, $teamA, $teamB, $playerA, $playerB];
}

test('start, pause, resume, end period, and clock recovery work seamlessly', function () {
    [$game, $period1, $teamA] = createReadyGameFixture();
    $startAction = app(StartGame::class);
    $pauseAction = app(PauseGame::class);
    $resumeAction = app(ResumeGame::class);
    $endPeriodAction = app(EndGamePeriod::class);
    $clockService = app(GameClockService::class);

    $started = $startAction->execute($game, $teamA, $game->created_by);

    expect($started->status)->toBe(GameStatus::Live)
        ->and($started->started_at)->not->toBeNull()
        ->and($started->clock_running)->toBeTrue()
        ->and($started->clock_remaining_seconds)->toBe(600)
        ->and($started->possession_game_team_id)->toBe($teamA->id)
        ->and($period1->fresh()->status)->toBe(PeriodStatus::Live)
        ->and($period1->fresh()->started_at)->not->toBeNull()
        ->and(GamePossessionChange::where('game_id', $game->id)->where('change_source', PossessionChangeSource::Initial)->count())->toBe(1);

    // Simulate 45 seconds elapsed (reload recovery)
    $this->travel(45)->seconds();
    expect($clockService->getRemainingSeconds($started->fresh()))->toBe(555);

    // Pause freezes remaining seconds
    $paused = $pauseAction->execute($started, $game->created_by);
    expect($paused->status)->toBe(GameStatus::Paused)
        ->and($paused->clock_running)->toBeFalse()
        ->and($paused->clock_remaining_seconds)->toBe(555);

    // Time passing while paused must not reduce clock
    $this->travel(30)->seconds();
    expect($clockService->getRemainingSeconds($paused->fresh()))->toBe(555);

    // Resume continues from 555
    $resumed = $resumeAction->execute($paused, $game->created_by);
    expect($resumed->status)->toBe(GameStatus::Live)
        ->and($resumed->clock_running)->toBeTrue()
        ->and($clockService->getRemainingSeconds($resumed->fresh()))->toBe(555);

    $this->travel(15)->seconds();
    $endedPeriod = $endPeriodAction->execute($resumed, $period1, $game->created_by);

    expect($endedPeriod->status)->toBe(PeriodStatus::Ended)
        ->and($endedPeriod->ended_at)->not->toBeNull()
        ->and($resumed->fresh()->status)->toBe(GameStatus::Paused)
        ->and($resumed->fresh()->clock_running)->toBeFalse()
        ->and($resumed->fresh()->clock_remaining_seconds)->toBe(540);
});

test('invalid status transitions, cross-game periods, and unauthorized actors are rejected', function () {
    [$game, $period1, $teamA] = createReadyGameFixture();
    $otherUser = User::factory()->create();
    $draftGame = Game::factory()->draft()->create();

    $startAction = app(StartGame::class);
    $pauseAction = app(PauseGame::class);
    $resumeAction = app(ResumeGame::class);
    $endPeriodAction = app(EndGamePeriod::class);
    $startNextPeriodAction = app(StartNextPeriod::class);
    $endGameAction = app(EndGame::class);
    $clockService = app(GameClockService::class);

    // Non-owner rejected
    expect(fn () => $startAction->execute($game, $teamA, $otherUser->id))
        ->toThrow(AuthorizationException::class);

    // Draft game cannot start directly
    expect(fn () => $startAction->execute($draftGame))
        ->toThrow(ValidationException::class);

    // Ready game cannot pause, resume, start next period, or end
    expect(fn () => $pauseAction->execute($game))->toThrow(ValidationException::class);
    expect(fn () => $resumeAction->execute($game))->toThrow(ValidationException::class);
    expect(fn () => $startNextPeriodAction->execute($game))->toThrow(ValidationException::class);
    expect(fn () => $endGameAction->execute($game, operatorConfirmed: true))->toThrow(ValidationException::class);

    // Start game -> cannot start again, cannot resume while live, cannot start next period while period 1 is still LIVE
    $liveGame = $startAction->execute($game, $teamA);
    expect(fn () => $startAction->execute($liveGame))->toThrow(ValidationException::class);
    expect(fn () => $resumeAction->execute($liveGame))->toThrow(ValidationException::class);
    expect(fn () => $startNextPeriodAction->execute($liveGame))->toThrow(ValidationException::class);

    // Cannot start clock while paused
    $pausedGame = $pauseAction->execute($liveGame);
    expect(fn () => $clockService->start($pausedGame))->toThrow(ValidationException::class);

    // Cross-game period rejected
    $otherGame = Game::factory()->live()->create();
    $otherPeriod = GamePeriod::factory()->for($otherGame)->live()->create();
    expect(fn () => $endPeriodAction->execute($pausedGame, $otherPeriod))->toThrow(ValidationException::class);
});

test('reaching 21 points in regulation flags win condition without auto-finishing until operator ends game', function () {
    [$game, $period1, $teamA, , $playerA] = createReadyGameFixture();
    $liveGame = app(StartGame::class)->execute($game, $teamA);
    $recordAction = app(RecordGamePlay::class);
    $outcomeService = app(GameOutcomeService::class);
    $endGameAction = app(EndGame::class);

    // Score 21 points (10 x 2P + 1 x 1P)
    for ($i = 0; $i < 10; $i++) {
        $recordAction->execute($liveGame, [
            'game_period_id' => $period1->id,
            'events' => [
                ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $teamA->id, 'game_player_id' => $playerA->id, 'shot_value' => 2],
            ],
        ]);
    }
    $recordAction->execute($liveGame, [
        'game_period_id' => $period1->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $teamA->id, 'game_player_id' => $playerA->id, 'shot_value' => 1],
        ],
    ]);

    $liveGame->refresh();
    $outcome = $outcomeService->evaluate($liveGame);

    // Human-in-the-loop: game remains LIVE until operator calls EndGame
    expect($liveGame->status)->toBe(GameStatus::Live)
        ->and($outcome['status'])->toBe('REGULATION_TARGET_REACHED')
        ->and($outcome['can_finish'])->toBeTrue()
        ->and($outcome['winner_game_team_id'])->toBe($teamA->id)
        ->and($outcome['winner_side'])->toBe('A');

    $finished = $endGameAction->execute($liveGame, $liveGame->created_by);
    expect($finished->status)->toBe(GameStatus::Finished)
        ->and($finished->finished_at)->not->toBeNull()
        ->and($finished->clock_running)->toBeFalse()
        ->and($period1->fresh()->status)->toBe(PeriodStatus::Ended);
});

test('regulation clock expiration with higher score allows finishing while tied score triggers overtime and 2-point OT win', function () {
    [$game, $period1, $teamA, $teamB, $playerA, $playerB] = createReadyGameFixture();
    $liveGame = app(StartGame::class)->execute($game, $teamA);
    $recordAction = app(RecordGamePlay::class);
    $endPeriodAction = app(EndGamePeriod::class);
    $startNextPeriodAction = app(StartNextPeriod::class);
    $outcomeService = app(GameOutcomeService::class);
    $endGameAction = app(EndGame::class);

    // Tied 2-2 in regulation
    $recordAction->execute($liveGame, [
        'game_period_id' => $period1->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $teamA->id, 'game_player_id' => $playerA->id, 'shot_value' => 2],
        ],
    ]);
    $recordAction->execute($liveGame, [
        'game_period_id' => $period1->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $teamB->id, 'game_player_id' => $playerB->id, 'shot_value' => 2],
        ],
    ]);

    // End regulation period with clock expired
    $this->travel(600)->seconds();
    $endPeriodAction->execute($liveGame, $period1);
    $liveGame->refresh();

    $tieOutcome = $outcomeService->evaluate($liveGame);
    expect($tieOutcome['status'])->toBe('OVERTIME_REQUIRED')
        ->and($tieOutcome['requires_overtime'])->toBeTrue()
        ->and($tieOutcome['can_finish'])->toBeFalse();

    // Cannot finish tied game without explicit operator confirmation
    expect(fn () => $endGameAction->execute($liveGame))->toThrow(ValidationException::class);

    // Enter Overtime (untimed by default: duration_seconds = 0) with PERIOD_RULE possession to Team B
    $otPeriod = $startNextPeriodAction->execute($liveGame, null, $teamB, $liveGame->created_by);
    $liveGame->refresh();

    expect($otPeriod->period_type)->toBe(PeriodType::Overtime)
        ->and($otPeriod->period_number)->toBe(2)
        ->and($otPeriod->duration_seconds)->toBe(0)
        ->and($otPeriod->status)->toBe(PeriodStatus::Live)
        ->and($liveGame->is_overtime)->toBeTrue()
        ->and($liveGame->possession_game_team_id)->toBe($teamB->id)
        ->and(GamePossessionChange::where('game_id', $liveGame->id)->where('change_source', PossessionChangeSource::PeriodRule)->count())->toBe(1);

    // Team A scores 1P (3-2) -> not yet 2 OT points
    $recordAction->execute($liveGame, [
        'game_period_id' => $otPeriod->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $teamA->id, 'game_player_id' => $playerA->id, 'shot_value' => 1],
        ],
    ]);
    expect($outcomeService->evaluate($liveGame->fresh())['can_finish'])->toBeFalse();

    // Team B scores 2P (3-4) -> Team B scored 2 points in OT, wins!
    $recordAction->execute($liveGame, [
        'game_period_id' => $otPeriod->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $teamB->id, 'game_player_id' => $playerB->id, 'shot_value' => 2],
        ],
    ]);

    $otOutcome = $outcomeService->evaluate($liveGame->fresh());
    expect($otOutcome['status'])->toBe('OVERTIME_TARGET_REACHED')
        ->and($otOutcome['can_finish'])->toBeTrue()
        ->and($otOutcome['winner_game_team_id'])->toBe($teamB->id);

    $finished = $endGameAction->execute($liveGame);
    expect($finished->status)->toBe(GameStatus::Finished);
});

test('regulation clock expiration with non-tied score allows finishing without overtime', function () {
    [$game, $period1, $teamA, , $playerA] = createReadyGameFixture();
    $liveGame = app(StartGame::class)->execute($game, $teamA);

    app(RecordGamePlay::class)->execute($liveGame, [
        'game_period_id' => $period1->id,
        'events' => [
            ['event_role' => EventRole::Primary, 'event_type' => EventType::Made, 'game_team_id' => $teamA->id, 'game_player_id' => $playerA->id, 'shot_value' => 2],
        ],
    ]);

    $this->travel(600)->seconds();
    app(EndGamePeriod::class)->execute($liveGame, $period1);

    $outcome = app(GameOutcomeService::class)->evaluate($liveGame->fresh());
    expect($outcome['status'])->toBe('REGULATION_WIN_BY_CLOCK')
        ->and($outcome['can_finish'])->toBeTrue()
        ->and($outcome['winner_game_team_id'])->toBe($teamA->id);

    // Starting next period when a winner already exists is rejected
    expect(fn () => app(StartNextPeriod::class)->execute($liveGame->fresh()))
        ->toThrow(ValidationException::class);

    $finished = app(EndGame::class)->execute($liveGame);
    expect($finished->status)->toBe(GameStatus::Finished);
});

test('operator confirmation allows ending an in-progress game early while rejecting unconfirmed early finish', function () {
    [$game, , $teamA] = createReadyGameFixture();
    $liveGame = app(StartGame::class)->execute($game, $teamA);
    $endGameAction = app(EndGame::class);

    expect(fn () => $endGameAction->execute($liveGame, $liveGame->created_by, operatorConfirmed: false))
        ->toThrow(ValidationException::class);

    $finished = $endGameAction->execute($liveGame, $liveGame->created_by, operatorConfirmed: true);
    expect($finished->status)->toBe(GameStatus::Finished);
});
