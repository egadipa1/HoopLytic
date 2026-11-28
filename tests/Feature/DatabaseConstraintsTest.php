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

test('deleting a user preserves historical game, plays, events, and possession changes via nullOnDelete', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Owner User',
        'email' => 'owner-delete@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $masterTeamId = DB::table('basketball_teams')->insertGetId([
        'user_id' => $userId,
        'name' => 'Master Team',
        'short_name' => 'MST',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $playerId = DB::table('players')->insertGetId([
        'basketball_team_id' => $masterTeamId,
        'name' => 'Master Player',
        'jersey_number' => '7',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $officialId = DB::table('officials')->insertGetId([
        'user_id' => $userId,
        'first_name' => 'Ref',
        'last_name' => 'One',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameId = DB::table('games')->insertGetId([
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameTeamId = DB::table('game_teams')->insertGetId([
        'game_id' => $gameId,
        'basketball_team_id' => $masterTeamId,
        'side' => 'A',
        'team_name_snapshot' => 'Master Team',
        'short_name_snapshot' => 'MST',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gamePlayerId = DB::table('game_players')->insertGetId([
        'game_team_id' => $gameTeamId,
        'player_id' => $playerId,
        'player_name_snapshot' => 'Master Player',
        'jersey_number_snapshot' => '7',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameOfficialId = DB::table('game_officials')->insertGetId([
        'game_id' => $gameId,
        'official_id' => $officialId,
        'name_snapshot' => 'Ref One',
        'role' => 'Crew Chief',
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
        'clock_seconds' => 590,
        'created_by' => $userId,
        'created_at' => now(),
    ]);

    $eventId = DB::table('game_events')->insertGetId([
        'play_id' => $playId,
        'game_team_id' => $gameTeamId,
        'game_player_id' => $gamePlayerId,
        'event_role' => 'PRIMARY',
        'event_type' => 'MADE',
        'shot_value' => 1,
        'points_awarded' => 1,
        'result' => 'MADE',
        'created_at' => now(),
    ]);

    $possessionId = DB::table('game_possession_changes')->insertGetId([
        'game_id' => $gameId,
        'play_id' => $playId,
        'game_period_id' => $periodId,
        'clock_seconds' => 590,
        'to_game_team_id' => $gameTeamId,
        'change_source' => 'INITIAL',
        'created_by' => $userId,
        'created_at' => now(),
    ]);

    DB::table('users')->where('id', $userId)->delete();

    $game = DB::table('games')->where('id', $gameId)->first();
    $gameTeam = DB::table('game_teams')->where('id', $gameTeamId)->first();
    $gamePlayer = DB::table('game_players')->where('id', $gamePlayerId)->first();
    $gameOfficial = DB::table('game_officials')->where('id', $gameOfficialId)->first();
    $play = DB::table('game_plays')->where('id', $playId)->first();
    $event = DB::table('game_events')->where('id', $eventId)->first();
    $possession = DB::table('game_possession_changes')->where('id', $possessionId)->first();

    expect($game)->not->toBeNull()
        ->and($game->created_by)->toBeNull()
        ->and($gameTeam)->not->toBeNull()
        ->and($gameTeam->basketball_team_id)->toBeNull()
        ->and($gamePlayer)->not->toBeNull()
        ->and($gamePlayer->player_id)->toBeNull()
        ->and($gameOfficial)->not->toBeNull()
        ->and($gameOfficial->official_id)->toBeNull()
        ->and($play)->not->toBeNull()
        ->and($play->created_by)->toBeNull()
        ->and($event)->not->toBeNull()
        ->and($possession)->not->toBeNull()
        ->and($possession->created_by)->toBeNull();
});

test('partial unique constraints reject duplicate master associations while allowing multiple temporary null rows', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Unique Test',
        'email' => 'unique-master@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $masterTeamId = DB::table('basketball_teams')->insertGetId([
        'user_id' => $userId,
        'name' => 'Alpha',
        'short_name' => 'ALP',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $playerId = DB::table('players')->insertGetId([
        'basketball_team_id' => $masterTeamId,
        'name' => 'Player One',
        'jersey_number' => '11',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $officialId = DB::table('officials')->insertGetId([
        'user_id' => $userId,
        'first_name' => 'Chief',
        'last_name' => 'Ref',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameId = DB::table('games')->insertGetId([
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Temporary game_teams (both basketball_team_id = null) must succeed
    $tempGameId = DB::table('games')->insertGetId([
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('game_teams')->insert([
        ['game_id' => $tempGameId, 'basketball_team_id' => null, 'side' => 'A', 'team_name_snapshot' => 'Temp A', 'created_at' => now(), 'updated_at' => now()],
        ['game_id' => $tempGameId, 'basketball_team_id' => null, 'side' => 'B', 'team_name_snapshot' => 'Temp B', 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Duplicate non-null basketball_team_id in same game must fail
    $gameTeamId = DB::table('game_teams')->insertGetId([
        'game_id' => $gameId,
        'basketball_team_id' => $masterTeamId,
        'side' => 'A',
        'team_name_snapshot' => 'Alpha',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    expect(fn () => DB::transaction(fn () => DB::table('game_teams')->insert([
        'game_id' => $gameId,
        'basketball_team_id' => $masterTeamId,
        'side' => 'B',
        'team_name_snapshot' => 'Alpha Duplicate',
        'created_at' => now(),
        'updated_at' => now(),
    ])))->toThrow(QueryException::class);

    // Temporary game_players (both player_id = null) must succeed
    DB::table('game_players')->insert([
        ['game_team_id' => $gameTeamId, 'player_id' => null, 'player_name_snapshot' => 'Temp P1', 'jersey_number_snapshot' => '1', 'created_at' => now(), 'updated_at' => now()],
        ['game_team_id' => $gameTeamId, 'player_id' => null, 'player_name_snapshot' => 'Temp P2', 'jersey_number_snapshot' => '2', 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Duplicate non-null player_id in same game_team must fail
    DB::table('game_players')->insert([
        'game_team_id' => $gameTeamId,
        'player_id' => $playerId,
        'player_name_snapshot' => 'Player One',
        'jersey_number_snapshot' => '11',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    expect(fn () => DB::transaction(fn () => DB::table('game_players')->insert([
        'game_team_id' => $gameTeamId,
        'player_id' => $playerId,
        'player_name_snapshot' => 'Player One Dup',
        'jersey_number_snapshot' => '99',
        'created_at' => now(),
        'updated_at' => now(),
    ])))->toThrow(QueryException::class);

    // Temporary game_officials (both official_id = null) must succeed
    DB::table('game_officials')->insert([
        ['game_id' => $gameId, 'official_id' => null, 'name_snapshot' => 'Temp Ref 1', 'role' => 'Umpire', 'created_at' => now(), 'updated_at' => now()],
        ['game_id' => $gameId, 'official_id' => null, 'name_snapshot' => 'Temp Ref 2', 'role' => 'Umpire', 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Duplicate non-null official_id in same game must fail
    DB::table('game_officials')->insert([
        'game_id' => $gameId,
        'official_id' => $officialId,
        'name_snapshot' => 'Chief Ref',
        'role' => 'Crew Chief',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    expect(fn () => DB::transaction(fn () => DB::table('game_officials')->insert([
        'game_id' => $gameId,
        'official_id' => $officialId,
        'name_snapshot' => 'Chief Ref Dup',
        'role' => 'Umpire',
        'created_at' => now(),
        'updated_at' => now(),
    ])))->toThrow(QueryException::class);
});

test('deleting a game team sets game_events.game_team_id to null instead of deleting the event', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Event NullOnDelete',
        'email' => 'event-null@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameId = DB::table('games')->insertGetId([
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameTeamId = DB::table('game_teams')->insertGetId([
        'game_id' => $gameId,
        'side' => 'A',
        'team_name_snapshot' => 'Team A',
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

    $eventId = DB::table('game_events')->insertGetId([
        'play_id' => $playId,
        'game_team_id' => $gameTeamId,
        'event_role' => 'PRIMARY',
        'event_type' => 'FOUL',
        'created_at' => now(),
    ]);

    DB::table('game_teams')->where('id', $gameTeamId)->delete();

    $event = DB::table('game_events')->where('id', $eventId)->first();

    expect($event)->not->toBeNull()
        ->and($event->game_team_id)->toBeNull();
});

test('basketball_teams.short_name and game_teams.short_name_snapshot enforce max 5 characters and store secondary_color_snapshot', function () {
    $userId = DB::table('users')->insertGetId([
        'name' => 'ShortName Test',
        'email' => 'shortname@test.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $teamId = DB::table('basketball_teams')->insertGetId([
        'user_id' => $userId,
        'name' => 'Five Char Team',
        'short_name' => 'ABCDE',
        'primary_color' => '#112233',
        'secondary_color' => '#445566',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect($teamId)->toBeGreaterThan(0);

    expect(fn () => DB::transaction(fn () => DB::table('basketball_teams')->insert([
        'user_id' => $userId,
        'name' => 'Six Char Team',
        'short_name' => 'ABCDEF',
        'created_at' => now(),
        'updated_at' => now(),
    ])))->toThrow(QueryException::class);

    $gameId = DB::table('games')->insertGetId([
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameTeamId = DB::table('game_teams')->insertGetId([
        'game_id' => $gameId,
        'side' => 'A',
        'team_name_snapshot' => 'Five Char Snapshot',
        'short_name_snapshot' => '12345',
        'team_color_snapshot' => '#112233',
        'secondary_color_snapshot' => '#445566',
        'logo_snapshot' => 'logos/team.png',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $gameTeam = DB::table('game_teams')->where('id', $gameTeamId)->first();
    expect($gameTeam->short_name_snapshot)->toBe('12345')
        ->and($gameTeam->secondary_color_snapshot)->toBe('#445566')
        ->and($gameTeam->logo_snapshot)->toBe('logos/team.png');

    expect(fn () => DB::transaction(fn () => DB::table('game_teams')->insert([
        'game_id' => $gameId,
        'side' => 'B',
        'team_name_snapshot' => 'Six Char Snapshot',
        'short_name_snapshot' => '123456',
        'created_at' => now(),
        'updated_at' => now(),
    ])))->toThrow(QueryException::class);
});
