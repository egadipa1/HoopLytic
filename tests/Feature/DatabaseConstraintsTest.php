<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('two active players in the same team cannot have the same jersey number', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Coach Test 1',
        'email' => 'coach1@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $teamId = DB::table('basketball_teams')->insertGetId([
        'user_id' => $userId,
        'name' => 'Team Alpha',
        'short_name' => 'ALP',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('players')->insert([
        'basketball_team_id' => $teamId,
        'name' => 'Player One',
        'jersey_number' => '23',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('players')->insert([
        'basketball_team_id' => $teamId,
        'name' => 'Player Two',
        'jersey_number' => '23',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('a soft-deleted player does not block reuse of the jersey number in the same team', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Coach Test 2',
        'email' => 'coach2@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $teamId = DB::table('basketball_teams')->insertGetId([
        'user_id' => $userId,
        'name' => 'Team Beta',
        'short_name' => 'BET',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Insert soft-deleted player #23
    DB::table('players')->insert([
        'basketball_team_id' => $teamId,
        'name' => 'Former Player',
        'jersey_number' => '23',
        'deleted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Insert active player with #23 must succeed
    $activePlayerId = DB::table('players')->insertGetId([
        'basketball_team_id' => $teamId,
        'name' => 'Current Player',
        'jersey_number' => '23',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect($activePlayerId)->toBeGreaterThan(0);
});

test('players in different teams can have the same jersey number', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Coach Test 3',
        'email' => 'coach3@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $teamA = DB::table('basketball_teams')->insertGetId([
        'user_id' => $userId,
        'name' => 'Team A',
        'short_name' => 'TMA',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $teamB = DB::table('basketball_teams')->insertGetId([
        'user_id' => $userId,
        'name' => 'Team B',
        'short_name' => 'TMB',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $playerA = DB::table('players')->insertGetId([
        'basketball_team_id' => $teamA,
        'name' => 'Player A',
        'jersey_number' => '23',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $playerB = DB::table('players')->insertGetId([
        'basketball_team_id' => $teamB,
        'name' => 'Player B',
        'jersey_number' => '23',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect($playerA)->toBeGreaterThan(0)
        ->and($playerB)->toBeGreaterThan(0);
});

test('game event primary requires event_type', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Op Test 1',
        'email' => 'op1@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameId = DB::table('games')->insertGetId([
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $periodId = DB::table('game_periods')->insertGetId([
        'game_id' => $gameId,
        'period_number' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $playId = DB::table('game_plays')->insertGetId([
        'game_id' => $gameId,
        'game_period_id' => $periodId,
        'sequence_number' => 1,
        'clock_seconds' => 600,
        'created_by' => $userId,
        'created_at' => now(),
    ]);

    expect(fn () => DB::table('game_events')->insert([
        'play_id' => $playId,
        'event_role' => 'PRIMARY',
        'event_type' => null,
        'created_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('game event non-primary must have null event_type', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Op Test 2',
        'email' => 'op2@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameId = DB::table('games')->insertGetId([
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $periodId = DB::table('game_periods')->insertGetId([
        'game_id' => $gameId,
        'period_number' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $playId = DB::table('game_plays')->insertGetId([
        'game_id' => $gameId,
        'game_period_id' => $periodId,
        'sequence_number' => 1,
        'clock_seconds' => 600,
        'created_by' => $userId,
        'created_at' => now(),
    ]);

    expect(fn () => DB::table('game_events')->insert([
        'play_id' => $playId,
        'event_role' => 'ASSIST',
        'event_type' => 'MADE',
        'created_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('game event valid primary and related events can be stored', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Op Test 3',
        'email' => 'op3@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameId = DB::table('games')->insertGetId([
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $periodId = DB::table('game_periods')->insertGetId([
        'game_id' => $gameId,
        'period_number' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $playId = DB::table('game_plays')->insertGetId([
        'game_id' => $gameId,
        'game_period_id' => $periodId,
        'sequence_number' => 1,
        'clock_seconds' => 600,
        'created_by' => $userId,
        'created_at' => now(),
    ]);

    $primaryId = DB::table('game_events')->insertGetId([
        'play_id' => $playId,
        'event_role' => 'PRIMARY',
        'event_type' => 'MADE',
        'shot_value' => 2,
        'points_awarded' => 2,
        'court_x' => 45.5,
        'court_y' => 20.0,
        'created_at' => now(),
    ]);

    $assistId = DB::table('game_events')->insertGetId([
        'play_id' => $playId,
        'event_role' => 'ASSIST',
        'event_type' => null,
        'created_at' => now(),
    ]);

    expect($primaryId)->toBeGreaterThan(0)
        ->and($assistId)->toBeGreaterThan(0);
});

test('game event court coordinates must be between 0 and 100', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Op Test 4',
        'email' => 'op4@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameId = DB::table('games')->insertGetId([
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $periodId = DB::table('game_periods')->insertGetId([
        'game_id' => $gameId,
        'period_number' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $playId = DB::table('game_plays')->insertGetId([
        'game_id' => $gameId,
        'game_period_id' => $periodId,
        'sequence_number' => 1,
        'clock_seconds' => 600,
        'created_by' => $userId,
        'created_at' => now(),
    ]);

    expect(fn () => DB::table('game_events')->insert([
        'play_id' => $playId,
        'event_role' => 'PRIMARY',
        'event_type' => 'MISSED',
        'court_x' => 105.0,
        'court_y' => 50.0,
        'created_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('game possession changes records transitions accurately', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Possession Test',
        'email' => 'possession@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameId = DB::table('games')->insertGetId([
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $teamAId = DB::table('game_teams')->insertGetId([
        'game_id' => $gameId,
        'side' => 'A',
        'team_name_snapshot' => 'Warriors',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $teamBId = DB::table('game_teams')->insertGetId([
        'game_id' => $gameId,
        'side' => 'B',
        'team_name_snapshot' => 'Lakers',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $possessionChangeId = DB::table('game_possession_changes')->insertGetId([
        'game_id' => $gameId,
        'from_game_team_id' => $teamAId,
        'to_game_team_id' => $teamBId,
        'change_source' => 'AUTOMATIC',
        'reason' => 'Defensive rebound',
        'created_by' => $userId,
        'created_at' => now(),
    ]);

    expect($possessionChangeId)->toBeGreaterThan(0);

    $record = DB::table('game_possession_changes')->where('id', $possessionChangeId)->first();
    expect($record->game_id)->toBe($gameId)
        ->and($record->from_game_team_id)->toBe($teamAId)
        ->and($record->to_game_team_id)->toBe($teamBId)
        ->and($record->change_source)->toBe('AUTOMATIC');
});
