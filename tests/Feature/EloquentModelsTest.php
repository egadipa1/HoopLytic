<?php

use App\Enums\EventRole;
use App\Enums\EventType;
use App\Enums\GameMode;
use App\Enums\GameStatus;
use App\Enums\PeriodStatus;
use App\Enums\PeriodType;
use App\Enums\PossessionChangeSource;
use App\Enums\TournamentStatus;
use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GameOfficial;
use App\Models\GamePeriod;
use App\Models\GamePlay;
use App\Models\GamePlayer;
use App\Models\GamePossessionChange;
use App\Models\GameTeam;
use App\Models\Official;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentBasketballTeam;
use App\Models\User;

test('user relationships to basketball domain entities', function () {
    $user = User::factory()->create();

    $team = BasketballTeam::create([
        'user_id' => $user->id,
        'name' => 'Jakarta Ballers',
        'short_name' => 'JKT',
    ]);

    $tournament = Tournament::create([
        'created_by' => $user->id,
        'name' => '3x3 National Cup',
    ]);

    $game = Game::create([
        'created_by' => $user->id,
        'game_mode' => GameMode::Regular,
    ]);

    $official = Official::create([
        'user_id' => $user->id,
        'first_name' => 'John',
        'last_name' => 'Doe',
    ]);

    expect($user->basketballTeams)->toHaveCount(1)
        ->and($user->basketballTeams->first()->id)->toBe($team->id)
        ->and($user->tournaments)->toHaveCount(1)
        ->and($user->tournaments->first()->id)->toBe($tournament->id)
        ->and($user->games)->toHaveCount(1)
        ->and($user->games->first()->id)->toBe($game->id)
        ->and($user->officials)->toHaveCount(1)
        ->and($user->officials->first()->id)->toBe($official->id);
});

test('basketball team and player relations with soft deletes', function () {
    $user = User::factory()->create();

    $team = BasketballTeam::create([
        'user_id' => $user->id,
        'name' => 'Bandung Slam',
        'short_name' => 'BDG',
    ]);

    $player = Player::create([
        'basketball_team_id' => $team->id,
        'name' => 'Michael Jordan',
        'jersey_number' => '23',
        'is_captain' => true,
    ]);

    expect($player->basketballTeam->id)->toBe($team->id)
        ->and($player->team->id)->toBe($team->id)
        ->and($team->players)->toHaveCount(1)
        ->and($team->players->first()->is_captain)->toBeTrue()
        ->and($player->full_display_name)->toBe('#23 Michael Jordan');

    // Test soft delete
    $player->delete();
    expect(Player::count())->toBe(0)
        ->and(Player::withTrashed()->count())->toBe(1);

    $team->delete();
    expect(BasketballTeam::count())->toBe(0)
        ->and(BasketballTeam::withTrashed()->count())->toBe(1);
});

test('tournament registration and belongs to many relationship', function () {
    $user = User::factory()->create();

    $tournament = Tournament::create([
        'created_by' => $user->id,
        'name' => 'FIBA 3x3 Qualifier',
        'status' => TournamentStatus::Ongoing,
    ]);

    $team = BasketballTeam::create([
        'user_id' => $user->id,
        'name' => 'Surabaya Kings',
        'short_name' => 'SBY',
    ]);

    TournamentBasketballTeam::create([
        'tournament_id' => $tournament->id,
        'basketball_team_id' => $team->id,
        'status' => 'ACTIVE',
    ]);

    expect($tournament->status)->toBe(TournamentStatus::Ongoing)
        ->and($tournament->basketballTeams)->toHaveCount(1)
        ->and($tournament->basketballTeams->first()->id)->toBe($team->id)
        ->and($team->tournaments)->toHaveCount(1)
        ->and($team->tournaments->first()->id)->toBe($tournament->id);
});

test('game full hierarchy relations, enums, snapshots, and hasManyThrough', function () {
    $user = User::factory()->create();

    $masterTeamA = BasketballTeam::create([
        'user_id' => $user->id,
        'name' => 'Team Alpha Original',
        'short_name' => 'ALP',
    ]);

    $masterTeamB = BasketballTeam::create([
        'user_id' => $user->id,
        'name' => 'Team Beta Original',
        'short_name' => 'BET',
    ]);

    $masterPlayer = Player::create([
        'basketball_team_id' => $masterTeamA->id,
        'name' => 'Player Master',
        'jersey_number' => '10',
    ]);

    $masterOfficial = Official::create([
        'user_id' => $user->id,
        'first_name' => 'Ref',
        'last_name' => 'One',
    ]);

    // Create game
    $game = Game::create([
        'created_by' => $user->id,
        'game_mode' => GameMode::Regular,
        'status' => GameStatus::Live,
        'current_period_number' => 1,
        'target_score' => 21,
    ]);

    // Create Game Teams with snapshots
    $teamA = GameTeam::create([
        'game_id' => $game->id,
        'basketball_team_id' => $masterTeamA->id,
        'side' => 'A',
        'team_name_snapshot' => 'Team Alpha Snapshot',
        'short_name_snapshot' => 'ALP',
    ]);

    $teamB = GameTeam::create([
        'game_id' => $game->id,
        'basketball_team_id' => $masterTeamB->id,
        'side' => 'B',
        'team_name_snapshot' => 'Team Beta Snapshot',
        'short_name_snapshot' => 'BET',
    ]);

    // Set initial possession
    $game->update(['possession_game_team_id' => $teamA->id]);

    // Create Game Player with snapshot
    $gamePlayerA1 = GamePlayer::create([
        'game_team_id' => $teamA->id,
        'player_id' => $masterPlayer->id,
        'player_name_snapshot' => 'Player Master Snapshot',
        'jersey_number_snapshot' => '10',
        'is_starter' => true,
    ]);

    // Temporary player on Team B without master player
    $gamePlayerB1 = GamePlayer::create([
        'game_team_id' => $teamB->id,
        'player_id' => null,
        'player_name_snapshot' => 'Guest Player',
        'jersey_number_snapshot' => '99',
        'is_starter' => true,
    ]);

    // Create Game Official
    $gameOfficial = GameOfficial::create([
        'game_id' => $game->id,
        'official_id' => $masterOfficial->id,
        'name_snapshot' => 'Ref One Snapshot',
        'role' => 'Crew Chief',
    ]);

    // Create Period
    $period = GamePeriod::create([
        'game_id' => $game->id,
        'period_number' => 1,
        'period_type' => PeriodType::Regulation,
        'status' => PeriodStatus::Live,
        'duration_seconds' => 600,
    ]);

    // Create Play
    $play = GamePlay::create([
        'game_id' => $game->id,
        'game_period_id' => $period->id,
        'sequence_number' => 1,
        'clock_seconds' => 580,
        'created_by' => $user->id,
    ]);

    // Create Primary Event (MADE 2pt shot)
    $primaryEvent = GameEvent::create([
        'play_id' => $play->id,
        'game_team_id' => $teamA->id,
        'game_player_id' => $gamePlayerA1->id,
        'event_role' => EventRole::Primary,
        'event_type' => EventType::Made,
        'shot_value' => 2,
        'points_awarded' => 2,
        'court_x' => 50.0,
        'court_y' => 25.0,
    ]);

    // Create Related Event (ASSIST by same team, no event_type)
    $assistEvent = GameEvent::create([
        'play_id' => $play->id,
        'game_team_id' => $teamA->id,
        'game_player_id' => $gamePlayerA1->id,
        'event_role' => EventRole::Assist,
        'event_type' => null,
    ]);

    // Create Possession Change
    $possessionChange = GamePossessionChange::create([
        'game_id' => $game->id,
        'play_id' => $play->id,
        'game_period_id' => $period->id,
        'clock_seconds' => 580,
        'from_game_team_id' => $teamA->id,
        'to_game_team_id' => $teamB->id,
        'change_source' => PossessionChangeSource::Automatic,
        'reason' => 'Made basket turnover',
        'created_by' => $user->id,
    ]);

    // Verify Enum Casts
    expect($game->game_mode)->toBe(GameMode::Regular)
        ->and($game->status)->toBe(GameStatus::Live)
        ->and($period->period_type)->toBe(PeriodType::Regulation)
        ->and($period->status)->toBe(PeriodStatus::Live)
        ->and($primaryEvent->event_role)->toBe(EventRole::Primary)
        ->and($primaryEvent->event_type)->toBe(EventType::Made)
        ->and($assistEvent->event_role)->toBe(EventRole::Assist)
        ->and($assistEvent->event_type)->toBeNull()
        ->and($possessionChange->change_source)->toBe(PossessionChangeSource::Automatic);

    // Verify Direct Relations
    expect($game->teamA->id)->toBe($teamA->id)
        ->and($game->teamB->id)->toBe($teamB->id)
        ->and($game->possessionGameTeam->id)->toBe($teamA->id)
        ->and($game->gameOfficials)->toHaveCount(1)
        ->and($game->gamePeriods)->toHaveCount(1);

    // Verify HasManyThrough
    expect($game->gamePlayers)->toHaveCount(2)
        ->and($game->gameEvents)->toHaveCount(2);

    // Verify GamePlay -> primaryEvents: HasMany
    expect($play->gameEvents)->toHaveCount(2)
        ->and($play->primaryEvents)->toHaveCount(1)
        ->and($play->primaryEvents->first()->id)->toBe($primaryEvent->id)
        ->and($play->primaryEvent()->id)->toBe($primaryEvent->id);

    // Verify Snapshots are preserved when master data changes
    $masterTeamA->update(['name' => 'Renamed Team A']);
    $masterPlayer->update(['name' => 'Renamed Player']);
    $masterOfficial->update(['first_name' => 'Renamed Ref']);

    expect($teamA->fresh()->team_name_snapshot)->toBe('Team Alpha Snapshot')
        ->and($gamePlayerA1->fresh()->player_name_snapshot)->toBe('Player Master Snapshot')
        ->and($gameOfficial->fresh()->name_snapshot)->toBe('Ref One Snapshot');

    // Verify temporary player behaves correctly
    expect($gamePlayerB1->isTemporary())->toBeTrue()
        ->and($gamePlayerA1->isTemporary())->toBeFalse();
});

test('game currentPeriod eager loading and query consistency', function () {
    $user = User::factory()->create();

    $game1 = Game::create([
        'created_by' => $user->id,
        'current_period_number' => 1,
    ]);

    $game2 = Game::create([
        'created_by' => $user->id,
        'current_period_number' => 2,
    ]);

    // Periods for game 1
    GamePeriod::create([
        'game_id' => $game1->id,
        'period_number' => 1,
        'period_type' => PeriodType::Regulation,
        'status' => PeriodStatus::Live,
    ]);

    // Periods for game 2 (period 1 ended, period 2 overtime live)
    GamePeriod::create([
        'game_id' => $game2->id,
        'period_number' => 1,
        'period_type' => PeriodType::Regulation,
        'status' => PeriodStatus::Ended,
    ]);
    GamePeriod::create([
        'game_id' => $game2->id,
        'period_number' => 2,
        'period_type' => PeriodType::Overtime,
        'status' => PeriodStatus::Live,
    ]);

    // Test single instance access
    expect($game1->currentPeriod->period_number)->toBe(1)
        ->and($game2->currentPeriod->period_number)->toBe(2)
        ->and($game2->currentPeriod->isOvertime())->toBeTrue();

    // Test eager loading across multiple games
    $loadedGames = Game::with('currentPeriod')->whereIn('id', [$game1->id, $game2->id])->orderBy('id')->get();

    expect($loadedGames)->toHaveCount(2)
        ->and($loadedGames[0]->currentPeriod->period_number)->toBe(1)
        ->and($loadedGames[1]->currentPeriod->period_number)->toBe(2);
});

test('game currentPeriod eager loading across at least three games with different current periods', function () {
    $user = User::factory()->create();

    // Create 3 games with different current_period_number
    $game1 = Game::create(['created_by' => $user->id, 'current_period_number' => 1]);
    $game2 = Game::create(['created_by' => $user->id, 'current_period_number' => 2]);
    $game3 = Game::create(['created_by' => $user->id, 'current_period_number' => 3]);

    // Give each game multiple periods (periods 1, 2, and 3)
    foreach ([$game1, $game2, $game3] as $g) {
        GamePeriod::create([
            'game_id' => $g->id,
            'period_number' => 1,
            'period_type' => PeriodType::Regulation,
            'status' => $g->current_period_number === 1 ? PeriodStatus::Live : PeriodStatus::Ended,
        ]);
        GamePeriod::create([
            'game_id' => $g->id,
            'period_number' => 2,
            'period_type' => PeriodType::Overtime,
            'status' => $g->current_period_number === 2 ? PeriodStatus::Live : ($g->current_period_number > 2 ? PeriodStatus::Ended : PeriodStatus::Pending),
        ]);
        GamePeriod::create([
            'game_id' => $g->id,
            'period_number' => 3,
            'period_type' => PeriodType::Overtime,
            'status' => $g->current_period_number === 3 ? PeriodStatus::Live : PeriodStatus::Pending,
        ]);
    }

    // 1. Test single model lazy access
    expect($game1->currentPeriod->period_number)->toBe(1)
        ->and($game2->currentPeriod->period_number)->toBe(2)
        ->and($game3->currentPeriod->period_number)->toBe(3);

    // 2. Test eager loading across all three games
    $eagerLoaded = Game::with('currentPeriod')
        ->whereIn('id', [$game1->id, $game2->id, $game3->id])
        ->orderBy('id')
        ->get();

    expect($eagerLoaded)->toHaveCount(3)
        // Verify Game 1 receives its own period 1 (not period 2 or 3)
        ->and($eagerLoaded[0]->id)->toBe($game1->id)
        ->and($eagerLoaded[0]->currentPeriod->game_id)->toBe($game1->id)
        ->and($eagerLoaded[0]->currentPeriod->period_number)->toBe(1)
        // Verify Game 2 receives its own period 2 (not period 1 or 3)
        ->and($eagerLoaded[1]->id)->toBe($game2->id)
        ->and($eagerLoaded[1]->currentPeriod->game_id)->toBe($game2->id)
        ->and($eagerLoaded[1]->currentPeriod->period_number)->toBe(2)
        // Verify Game 3 receives its own period 3 (not period 1 or 2)
        ->and($eagerLoaded[2]->id)->toBe($game3->id)
        ->and($eagerLoaded[2]->currentPeriod->game_id)->toBe($game3->id)
        ->and($eagerLoaded[2]->currentPeriod->period_number)->toBe(3);
});

test('game play can hold multiple primary events under primaryEvents hasMany relation', function () {
    $user = User::factory()->create();

    $game = Game::create(['created_by' => $user->id]);
    $team = GameTeam::create(['game_id' => $game->id, 'side' => 'A', 'team_name_snapshot' => 'Team A']);
    $player = GamePlayer::create([
        'game_team_id' => $team->id,
        'player_name_snapshot' => 'Player 1',
        'jersey_number_snapshot' => '07',
    ]);
    $period = GamePeriod::create([
        'game_id' => $game->id,
        'period_number' => 1,
        'status' => PeriodStatus::Live,
    ]);

    $play = GamePlay::create([
        'game_id' => $game->id,
        'game_period_id' => $period->id,
        'sequence_number' => 1,
        'clock_seconds' => 450,
        'created_by' => $user->id,
    ]);

    // Insert 1st Primary Event: FOUL
    $primary1 = GameEvent::create([
        'play_id' => $play->id,
        'game_team_id' => $team->id,
        'game_player_id' => $player->id,
        'event_role' => EventRole::Primary,
        'event_type' => EventType::Foul,
        'sequence_number' => 1,
    ]);

    // Insert 2nd Primary Event: TURNOVER (e.g. offensive foul leading to turnover)
    $primary2 = GameEvent::create([
        'play_id' => $play->id,
        'game_team_id' => $team->id,
        'game_player_id' => $player->id,
        'event_role' => EventRole::Primary,
        'event_type' => EventType::Turnover,
        'sequence_number' => 2,
    ]);

    // Insert Related Event: FOUL_DRAWN (null event_type)
    $related = GameEvent::create([
        'play_id' => $play->id,
        'game_team_id' => $team->id,
        'game_player_id' => $player->id,
        'event_role' => EventRole::FoulDrawn,
        'event_type' => null,
        'sequence_number' => 3,
    ]);

    // Assert HasMany primaryEvents returns all primary events (count = 2)
    expect($play->gameEvents)->toHaveCount(3)
        ->and($play->primaryEvents)->toHaveCount(2)
        ->and($play->primaryEvents->pluck('id')->all())->toBe([$primary1->id, $primary2->id])
        ->and($play->primaryEvents->pluck('event_type')->all())->toBe([EventType::Foul, EventType::Turnover])
        // Verify helper primaryEvent() returns the first primary event without restricting the collection
        ->and($play->primaryEvent()->id)->toBe($primary1->id);
});
