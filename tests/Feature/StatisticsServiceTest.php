<?php

use App\Enums\EventRole;
use App\Enums\EventType;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePeriod;
use App\Models\GamePlay;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use App\Services\StatisticsCalculator;
use App\Services\StatisticsService;
use Database\Factories\GamePeriodFactory;
use Database\Factories\GamePlayerFactory;
use Database\Factories\GamePlayFactory;
use Database\Factories\GameTeamFactory;

beforeEach(function () {
    GameTeamFactory::resetAllocations();
    GamePlayerFactory::resetAllocations();
    GamePeriodFactory::resetAllocations();
    GamePlayFactory::resetAllocations();
});

test('calculates player and team box score statistics accurately without double counting', function () {
    $game = Game::factory()->create();
    $period = GamePeriod::factory()->for($game)->create();
    $teamA = GameTeam::factory()->for($game)->sideA()->create(['team_name_snapshot' => 'Team Alpha']);
    $teamB = GameTeam::factory()->for($game)->sideB()->create(['team_name_snapshot' => 'Team Beta']);

    $playerA1 = GamePlayer::factory()->for($teamA)->create(['jersey_number_snapshot' => '1']);
    $playerA2 = GamePlayer::factory()->for($teamA)->create(['jersey_number_snapshot' => '2']);
    $playerB1 = GamePlayer::factory()->for($teamB)->create(['jersey_number_snapshot' => '10']);

    // Play 1: Player A1 makes 1P layup assisted by Player A2
    $play1 = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($play1)->for($teamA)->for($playerA1)->made(1, 'Layup')->create(['sequence_number' => 1]);
    GameEvent::factory()->for($play1)->for($teamA)->for($playerA2)->assist()->create(['sequence_number' => 2]);

    // Play 2: Player A1 makes 2P jump shot
    $play2 = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($play2)->for($teamA)->for($playerA1)->made(2, 'Jump Shot')->create(['sequence_number' => 1]);

    // Play 3: Player A1 misses 2P, Player A2 grabs offensive rebound
    $play3 = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($play3)->for($teamA)->for($playerA1)->missed(2, 'Jump Shot')->create(['sequence_number' => 1]);
    GameEvent::factory()->for($play3)->for($teamA)->for($playerA2)->rebound('Offensive Rebound')->create(['sequence_number' => 2]);

    // Play 4: Player A2 misses 1P, Player B1 grabs defensive rebound
    $play4 = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($play4)->for($teamA)->for($playerA2)->missed(1, 'Layup')->create(['sequence_number' => 1]);
    GameEvent::factory()->for($play4)->for($teamB)->for($playerB1)->rebound('Defensive Rebound')->create(['sequence_number' => 2]);

    // Play 5: Player A1 commits turnover, Player B1 gets steal
    $play5 = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($play5)->for($teamA)->for($playerA1)->turnover('Bad Pass')->create(['sequence_number' => 1]);
    GameEvent::factory()->for($play5)->for($teamB)->for($playerB1)->steal()->create(['sequence_number' => 2]);

    /** @var StatisticsService $service */
    $service = app(StatisticsService::class);
    $a1Stats = $service->getPlayerStats($game, $playerA1);
    $a2Stats = $service->getPlayerStats($game, $playerA2);
    $teamAStats = $service->getTeamStats($game, $teamA);
    $teamBStats = $service->getTeamStats($game, $teamB);
    $fullStats = $service->getGameStatistics($game);

    // Player A1: 1/1 1P, 1/2 2P -> 2/3 FG (66.7%), 3 PTS, 1 TO
    expect($a1Stats)->toMatchArray([
        'pts' => 3,
        'fgm' => 2,
        'fga' => 3,
        'fg_pct' => 66.7,
        'one_pm' => 1,
        'one_pa' => 1,
        'one_p_pct' => 100.0,
        'two_pm' => 1,
        'two_pa' => 2,
        'two_p_pct' => 50.0,
        'ftm' => 0,
        'fta' => 0,
        'ft_pct' => 0.0,
        'oreb' => 0,
        'dreb' => 0,
        'reb' => 0,
        'ast' => 0,
        'stl' => 0,
        'to' => 1,
        'pf' => 0,
    ]);

    // Player A2: 0/1 1P, 1 OREB, 1 AST
    expect($a2Stats)->toMatchArray([
        'pts' => 0,
        'fgm' => 0,
        'fga' => 1,
        'one_pm' => 0,
        'one_pa' => 1,
        'oreb' => 1,
        'dreb' => 0,
        'reb' => 1,
        'ast' => 1,
    ]);

    // Team A: 2/4 FG (50.0%), 3 PTS, 1 OREB, 1 AST, 1 TO
    expect($teamAStats)->toMatchArray([
        'pts' => 3,
        'fgm' => 2,
        'fga' => 4,
        'fg_pct' => 50.0,
        'oreb' => 1,
        'dreb' => 0,
        'reb' => 1,
        'ast' => 1,
        'stl' => 0,
        'to' => 1,
        'pf' => 0,
        'team_fouls' => 0,
    ]);

    // Team B: 1 DREB, 1 STL
    expect($teamBStats)->toMatchArray([
        'pts' => 0,
        'dreb' => 1,
        'reb' => 1,
        'stl' => 1,
    ]);

    expect($fullStats['game_id'])->toBe($game->id)
        ->and($fullStats['teams']['A']['stats'])->toBe($teamAStats)
        ->and($fullStats['teams']['B']['stats'])->toBe($teamBStats)
        ->and($fullStats['players']['A'])->toHaveCount(2)
        ->and($fullStats['players']['B'])->toHaveCount(1);
});

test('voided events and events under voided plays are excluded from statistics', function () {
    $game = Game::factory()->create();
    $period = GamePeriod::factory()->for($game)->create();
    $team = GameTeam::factory()->for($game)->sideA()->create();
    $player = GamePlayer::factory()->for($team)->create();

    // Active play with 1 active event and 1 voided event
    $activePlay = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($activePlay)->for($team)->for($player)->made(1, 'Layup')->create(['sequence_number' => 1]);
    GameEvent::factory()->for($activePlay)->for($team)->for($player)->made(2, 'Jump Shot')->voided('Wrong shot')->create(['sequence_number' => 2]);

    // Voided play with active event row
    $voidedPlay = GamePlay::factory()->for($game)->for($period)->voided('Play cancelled')->create();
    GameEvent::factory()->for($voidedPlay)->for($team)->for($player)->made(2, 'Jump Shot')->create(['sequence_number' => 1]);

    /** @var StatisticsService $service */
    $service = app(StatisticsService::class);
    $stats = $service->getPlayerStats($game, $player);

    expect($stats['pts'])->toBe(1)
        ->and($stats['fgm'])->toBe(1)
        ->and($stats['fga'])->toBe(1)
        ->and($stats['two_pm'])->toBe(0)
        ->and($stats['two_pa'])->toBe(0);
});

test('free throws use EventRole::FreeThrow and count toward FT and PTS without inflating FG', function () {
    $game = Game::factory()->create();
    $period = GamePeriod::factory()->for($game)->create();
    $teamA = GameTeam::factory()->for($game)->sideA()->create();
    $teamB = GameTeam::factory()->for($game)->sideB()->create();
    $shooter = GamePlayer::factory()->for($teamA)->create();
    $fouler = GamePlayer::factory()->for($teamB)->create();

    $play = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($play)->for($teamB)->for($fouler)->foul('Personal Foul')->create(['sequence_number' => 1]);
    GameEvent::factory()->for($play)->for($teamA)->for($shooter)->freeThrow(true)->create(['sequence_number' => 2]);
    GameEvent::factory()->for($play)->for($teamA)->for($shooter)->freeThrow(false)->create(['sequence_number' => 3]);

    /** @var StatisticsService $service */
    $service = app(StatisticsService::class);
    $stats = $service->getPlayerStats($game, $shooter);

    expect($stats['pts'])->toBe(1)
        ->and($stats['ftm'])->toBe(1)
        ->and($stats['fta'])->toBe(2)
        ->and($stats['ft_pct'])->toBe(50.0)
        ->and($stats['fgm'])->toBe(0)
        ->and($stats['fga'])->toBe(0)
        ->and($stats['one_pm'])->toBe(0)
        ->and($stats['one_pa'])->toBe(0);
});

test('offensive foul counts as PF and team foul without counting as TO', function () {
    $game = Game::factory()->create();
    $period = GamePeriod::factory()->for($game)->create();
    $team = GameTeam::factory()->for($game)->sideA()->create();
    $player = GamePlayer::factory()->for($team)->create();

    $play = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($play)->for($team)->for($player)->foul('Offensive Foul')->create();

    /** @var StatisticsService $service */
    $service = app(StatisticsService::class);
    $playerStats = $service->getPlayerStats($game, $player);
    $teamStats = $service->getTeamStats($game, $team);

    expect($playerStats['pf'])->toBe(1)
        ->and($playerStats['to'])->toBe(0)
        ->and($teamStats['pf'])->toBe(1)
        ->and($teamStats['to'])->toBe(0)
        ->and($teamStats['team_fouls'])->toBe(1);
});

test('team fouls count personal and offensive fouls while excluding technical and unsportsmanlike fouls', function () {
    $game = Game::factory()->create();
    $period = GamePeriod::factory()->for($game)->create();
    $team = GameTeam::factory()->for($game)->sideA()->create();
    $player = GamePlayer::factory()->for($team)->create();

    $play1 = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($play1)->for($team)->for($player)->foul('Personal Foul')->create();

    $play2 = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($play2)->for($team)->for($player)->foul('Offensive Foul')->create();

    $play3 = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($play3)->for($team)->for($player)->foul('Technical Foul')->create();

    $play4 = GamePlay::factory()->for($game)->for($period)->create();
    GameEvent::factory()->for($play4)->for($team)->for($player)->foul('Unsportsmanlike Foul')->create();

    /** @var StatisticsService $service */
    $service = app(StatisticsService::class);
    $playerStats = $service->getPlayerStats($game, $player);
    $teamStats = $service->getTeamStats($game, $team);

    expect($playerStats['pf'])->toBe(4)
        ->and($teamStats['pf'])->toBe(4)
        ->and($teamStats['team_fouls'])->toBe(2);
});

test('game with no events returns zeroed stats and zero percentages', function () {
    $game = Game::factory()->create();
    $teamA = GameTeam::factory()->for($game)->sideA()->create();
    $teamB = GameTeam::factory()->for($game)->sideB()->create();
    $playerA = GamePlayer::factory()->for($teamA)->create();

    /** @var StatisticsService $service */
    $service = app(StatisticsService::class);
    $stats = $service->getGameStatistics($game);

    expect($stats['teams']['A']['stats'])->toBe([
        'pts' => 0,
        'fgm' => 0,
        'fga' => 0,
        'fg_pct' => 0.0,
        'one_pm' => 0,
        'one_pa' => 0,
        'one_p_pct' => 0.0,
        'two_pm' => 0,
        'two_pa' => 0,
        'two_p_pct' => 0.0,
        'ftm' => 0,
        'fta' => 0,
        'ft_pct' => 0.0,
        'oreb' => 0,
        'dreb' => 0,
        'reb' => 0,
        'ast' => 0,
        'stl' => 0,
        'to' => 0,
        'pf' => 0,
        'team_fouls' => 0,
    ])
        ->and($stats['teams']['B']['stats']['fg_pct'])->toBe(0.0)
        ->and($stats['players']['A'][0]['game_player_id'])->toBe($playerA->id)
        ->and($stats['players']['A'][0]['stats']['ft_pct'])->toBe(0.0);
});

test('calculator falls back to shooter team comparison when rebound subtype is omitted', function () {
    $calculator = new StatisticsCalculator;

    $missed = new GameEvent([
        'play_id' => 10,
        'game_team_id' => 100,
        'game_player_id' => 1,
        'event_role' => EventRole::Primary,
        'event_type' => EventType::Missed,
        'shot_value' => 1,
        'points_awarded' => 0,
    ]);

    $offensiveReb = new GameEvent([
        'play_id' => 10,
        'game_team_id' => 100,
        'game_player_id' => 2,
        'event_role' => EventRole::Rebound,
        'event_type' => null,
        'event_subtype' => null,
        'points_awarded' => 0,
    ]);

    $defensiveReb = new GameEvent([
        'play_id' => 10,
        'game_team_id' => 200,
        'game_player_id' => 3,
        'event_role' => EventRole::Rebound,
        'event_type' => null,
        'event_subtype' => null,
        'points_awarded' => 0,
    ]);

    $events = collect([$missed, $offensiveReb, $defensiveReb]);

    expect($calculator->calculatePlayerStats($events, 2)['oreb'])->toBe(1)
        ->and($calculator->calculatePlayerStats($events, 2)['dreb'])->toBe(0)
        ->and($calculator->calculatePlayerStats($events, 3)['oreb'])->toBe(0)
        ->and($calculator->calculatePlayerStats($events, 3)['dreb'])->toBe(1);
});
