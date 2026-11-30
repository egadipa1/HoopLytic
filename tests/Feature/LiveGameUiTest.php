<?php

use App\Enums\GameStatus;
use App\Enums\PeriodStatus;
use App\Models\Game;
use App\Models\GamePeriod;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use App\Models\User;
use App\Services\PossessionService;
use Inertia\Testing\AssertableInertia as Assert;

function createLiveGameContext(?User $owner = null): array
{
    $user = $owner ?? User::factory()->create();

    $game = Game::factory()->live()->create([
        'created_by' => $user->id,
        'competition_name' => 'FIBA 3x3 Live Test',
        'current_period_number' => 1,
        'period_duration_seconds' => 600,
        'clock_remaining_seconds' => 540,
        'clock_running' => false,
        'target_score' => 21,
        'overtime_target_points' => 2,
    ]);

    $teamA = GameTeam::factory()->for($game)->sideA()->create([
        'team_name_snapshot' => 'Jakarta Hoops',
        'short_name_snapshot' => 'JKT',
        'team_color_snapshot' => '#2563eb',
        'final_score' => 0,
    ]);

    $teamB = GameTeam::factory()->for($game)->sideB()->create([
        'team_name_snapshot' => 'Bandung Ballers',
        'short_name_snapshot' => 'BDG',
        'team_color_snapshot' => '#dc2626',
        'final_score' => 0,
    ]);

    $playerA1 = GamePlayer::factory()->for($teamA)->create([
        'player_name_snapshot' => 'Andi',
        'jersey_number_snapshot' => 7,
        'is_starter' => true,
        'is_captain' => true,
    ]);

    $playerA2 = GamePlayer::factory()->for($teamA)->create([
        'player_name_snapshot' => 'Budi',
        'jersey_number_snapshot' => 10,
        'is_starter' => true,
    ]);

    $playerB1 = GamePlayer::factory()->for($teamB)->create([
        'player_name_snapshot' => 'Candra',
        'jersey_number_snapshot' => 3,
        'is_starter' => true,
    ]);

    $period = GamePeriod::factory()->for($game)->live()->create([
        'period_number' => 1,
        'duration_seconds' => 600,
    ]);

    app(PossessionService::class)->setInitialPossession(
        game: $game,
        toTeam: $teamA,
        actorUserId: $user->id,
        reason: 'Initial possession',
        period: $period,
        clockSeconds: 540,
    );

    return compact('user', 'game', 'teamA', 'teamB', 'playerA1', 'playerA2', 'playerB1', 'period');
}

test('owner can render live game page with authoritative state', function () {
    $ctx = createLiveGameContext();

    $response = $this
        ->actingAs($ctx['user'])
        ->get(route('games.live', [
            'current_team' => $ctx['user']->currentTeam->slug,
            'game' => $ctx['game']->id,
        ]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('games/Live')
        ->where('game.id', $ctx['game']->id)
        ->where('game.status', GameStatus::Live->value)
        ->where('game.clockRemainingSeconds', 540)
        ->where('game.possessionGameTeamId', $ctx['teamA']->id)
        ->where('teams.A.name', 'Jakarta Hoops')
        ->where('teams.B.name', 'Bandung Ballers')
        ->has('teams.A.players', 2)
        ->has('teams.B.players', 1)
        ->has('periods', 1)
        ->where('outcome.status', 'IN_PROGRESS')
        ->where('statistics.game_id', $ctx['game']->id)
        ->where('realtime.reverbConfigured', false),
    );
});

test('unauthorized user cannot view or mutate another users live game', function () {
    $ctx = createLiveGameContext();
    $otherUser = User::factory()->create();
    $slug = $otherUser->currentTeam->slug;

    $this->actingAs($otherUser)
        ->get(route('games.live', ['current_team' => $slug, 'game' => $ctx['game']->id]))
        ->assertForbidden();

    $this->actingAs($otherUser)
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $ctx['game']->id]), [
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MADE',
                    'event_subtype' => 'Jump Shot',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'shot_value' => 1,
                ],
            ],
        ])
        ->assertForbidden();

    $this->actingAs($otherUser)
        ->post(route('games.possession.store', ['current_team' => $slug, 'game' => $ctx['game']->id]), [
            'game_team_id' => $ctx['teamB']->id,
        ])
        ->assertForbidden();

    $this->actingAs($otherUser)
        ->post(route('games.pause', ['current_team' => $slug, 'game' => $ctx['game']->id]))
        ->assertForbidden();
});

test('operator can record made shot with assist, coordinates, and automatic possession change', function () {
    $ctx = createLiveGameContext();
    $slug = $ctx['user']->currentTeam->slug;

    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $ctx['game']->id]), [
            'game_period_id' => $ctx['period']->id,
            'clock_seconds' => 512,
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MADE',
                    'event_subtype' => 'Jump Shot',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'shot_value' => 2,
                    'points_awarded' => 2,
                    'court_x' => 74.5,
                    'court_y' => 48.0,
                ],
                [
                    'event_role' => 'ASSIST',
                    'event_type' => null,
                    'event_subtype' => 'Assist',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA2']->id,
                    'related_game_player_id' => $ctx['playerA1']->id,
                ],
            ],
        ])
        ->assertRedirect();

    $ctx['game']->refresh();
    $ctx['teamA']->refresh();

    expect($ctx['teamA']->final_score)->toBe(2)
        ->and($ctx['game']->possession_game_team_id)->toBe($ctx['teamB']->id);

    // Reload page and verify state & statistics
    $this->actingAs($ctx['user'])
        ->get(route('games.live', ['current_team' => $slug, 'game' => $ctx['game']->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('teams.A.finalScore', 2)
            ->where('game.possessionGameTeamId', $ctx['teamB']->id)
            ->has('plays', 1)
            ->where('plays.0.events.0.courtX', 74.5)
            ->where('plays.0.events.1.eventRole', 'ASSIST')
            ->where('statistics.teams.A.stats.pts', 2)
            ->where('statistics.teams.A.stats.two_pm', 1)
            ->where('statistics.teams.A.stats.ast', 1),
        );
});

test('operator can record missed with rebound, foul with free throws, and turnover with steal', function () {
    $ctx = createLiveGameContext();
    $slug = $ctx['user']->currentTeam->slug;

    // 1. MISSED + Defensive Rebound (Team B rebounds Team A miss -> possession moves to Team B)
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $ctx['game']->id]), [
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MISSED',
                    'event_subtype' => 'Layup',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'shot_value' => 1,
                ],
                [
                    'event_role' => 'REBOUND',
                    'event_type' => null,
                    'event_subtype' => 'Defensive Rebound',
                    'game_team_id' => $ctx['teamB']->id,
                    'game_player_id' => $ctx['playerB1']->id,
                    'related_game_player_id' => $ctx['playerA1']->id,
                ],
            ],
        ])
        ->assertRedirect();

    expect($ctx['game']->fresh()->possession_game_team_id)->toBe($ctx['teamB']->id);

    // 2. FOUL + FOUL_DRAWN + FREE_THROW
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $ctx['game']->id]), [
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'FOUL',
                    'event_subtype' => 'Personal Foul',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'related_game_player_id' => $ctx['playerB1']->id,
                ],
                [
                    'event_role' => 'FOUL_DRAWN',
                    'event_type' => null,
                    'event_subtype' => 'Foul Drawn',
                    'game_team_id' => $ctx['teamB']->id,
                    'game_player_id' => $ctx['playerB1']->id,
                    'related_game_player_id' => $ctx['playerA1']->id,
                ],
                [
                    'event_role' => 'FREE_THROW',
                    'event_type' => null,
                    'event_subtype' => 'Free Throw Made',
                    'game_team_id' => $ctx['teamB']->id,
                    'game_player_id' => $ctx['playerB1']->id,
                    'shot_value' => 1,
                    'points_awarded' => 1,
                    'result' => 'MADE',
                ],
            ],
        ])
        ->assertRedirect();

    expect($ctx['teamB']->fresh()->final_score)->toBe(1);

    // 3. TURNOVER + STEAL (Team B turns it over -> possession flips to Team A)
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $ctx['game']->id]), [
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'TURNOVER',
                    'event_subtype' => 'Bad Pass',
                    'game_team_id' => $ctx['teamB']->id,
                    'game_player_id' => $ctx['playerB1']->id,
                    'related_game_player_id' => $ctx['playerA2']->id,
                ],
                [
                    'event_role' => 'STEAL',
                    'event_type' => null,
                    'event_subtype' => 'Steal',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA2']->id,
                    'related_game_player_id' => $ctx['playerB1']->id,
                ],
            ],
        ])
        ->assertRedirect();

    expect($ctx['game']->fresh()->possession_game_team_id)->toBe($ctx['teamA']->id);
});

test('operator can update and void plays while preserving audit history and recalculating state', function () {
    $ctx = createLiveGameContext();
    $slug = $ctx['user']->currentTeam->slug;

    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $ctx['game']->id]), [
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MADE',
                    'event_subtype' => 'Jump Shot',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'shot_value' => 1,
                ],
            ],
        ])
        ->assertRedirect();

    $play = $ctx['game']->gamePlays()->firstOrFail();
    expect($ctx['teamA']->fresh()->final_score)->toBe(1);

    // Update play from 1PT to 2PT
    $this->actingAs($ctx['user'])
        ->patch(route('games.plays.update', [
            'current_team' => $slug,
            'game' => $ctx['game']->id,
            'play' => $play->id,
        ]), [
            'correction_reason' => 'Behind the arc',
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MADE',
                    'event_subtype' => 'Jump Shot',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'shot_value' => 2,
                ],
            ],
        ])
        ->assertRedirect();

    expect($ctx['teamA']->fresh()->final_score)->toBe(2)
        ->and($play->fresh()->gameEvents()->count())->toBe(2);

    // Void play requires correction_reason
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.void', [
            'current_team' => $slug,
            'game' => $ctx['game']->id,
            'play' => $play->id,
        ]), [])
        ->assertSessionHasErrors('correction_reason');

    // Valid void
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.void', [
            'current_team' => $slug,
            'game' => $ctx['game']->id,
            'play' => $play->id,
        ]), [
            'correction_reason' => 'Recorded on wrong possession',
        ])
        ->assertRedirect();

    expect($ctx['teamA']->fresh()->final_score)->toBe(0)
        ->and($play->fresh()->voided_at)->not->toBeNull()
        ->and($ctx['game']->fresh()->possession_game_team_id)->toBe($ctx['teamA']->id);
});

test('operator can control manual possession and game lifecycle transitions', function () {
    $user = User::factory()->create();
    $slug = $user->currentTeam->slug;

    $game = Game::factory()->ready()->create([
        'created_by' => $user->id,
        'period_duration_seconds' => 600,
        'clock_remaining_seconds' => 600,
    ]);
    $teamA = GameTeam::factory()->for($game)->sideA()->create();
    $teamB = GameTeam::factory()->for($game)->sideB()->create();
    GamePeriod::factory()->for($game)->create([
        'period_number' => 1,
        'status' => PeriodStatus::Pending,
    ]);

    // Start game
    $this->actingAs($user)
        ->post(route('games.start', ['current_team' => $slug, 'game' => $game->id]), [
            'initial_possession_game_team_id' => $teamA->id,
            'start_clock' => true,
        ])
        ->assertRedirect();

    expect($game->fresh()->status)->toBe(GameStatus::Live)
        ->and($game->fresh()->possession_game_team_id)->toBe($teamA->id);

    // Manual possession change to Team B
    $this->actingAs($user)
        ->post(route('games.possession.store', ['current_team' => $slug, 'game' => $game->id]), [
            'game_team_id' => $teamB->id,
        ])
        ->assertRedirect();

    expect($game->fresh()->possession_game_team_id)->toBe($teamB->id);

    // Pause
    $this->actingAs($user)
        ->post(route('games.pause', ['current_team' => $slug, 'game' => $game->id]))
        ->assertRedirect();
    expect($game->fresh()->status)->toBe(GameStatus::Paused);

    // Resume
    $this->actingAs($user)
        ->post(route('games.resume', ['current_team' => $slug, 'game' => $game->id]))
        ->assertRedirect();
    expect($game->fresh()->status)->toBe(GameStatus::Live);

    // End period
    $this->actingAs($user)
        ->post(route('games.periods.end', ['current_team' => $slug, 'game' => $game->id]))
        ->assertRedirect();
    expect($game->fresh()->status)->toBe(GameStatus::Paused);

    // Start next period (Overtime)
    $this->actingAs($user)
        ->post(route('games.periods.next', ['current_team' => $slug, 'game' => $game->id]))
        ->assertRedirect();
    expect($game->fresh()->is_overtime)->toBeTrue()
        ->and($game->fresh()->current_period_number)->toBe(2);

    // Finish with operator confirmation
    $this->actingAs($user)
        ->post(route('games.finish', ['current_team' => $slug, 'game' => $game->id]), [
            'operator_confirmed' => true,
        ])
        ->assertRedirect();
    expect($game->fresh()->status)->toBe(GameStatus::Finished);
});

test('invalid play payloads return validation errors', function () {
    $ctx = createLiveGameContext();
    $slug = $ctx['user']->currentTeam->slug;

    // Empty events
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $ctx['game']->id]), [
            'events' => [],
        ])
        ->assertSessionHasErrors('events');

    // Out-of-bounds court coordinates
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $ctx['game']->id]), [
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MADE',
                    'event_subtype' => 'Jump Shot',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'court_x' => 150,
                    'court_y' => -5,
                ],
            ],
        ])
        ->assertSessionHasErrors(['events.0.court_x', 'events.0.court_y']);
});

test('contextual action payloads record foul, turnover, rebound, and possession transitions accurately', function () {
    $ctx = createLiveGameContext();
    $slug = $ctx['user']->currentTeam->slug;
    $game = $ctx['game'];

    // 1. Personal Foul by Defense (Team B) on Offense (Team A) + 1 Made FT
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $game->id]), [
            'game_period_id' => $ctx['period']->id,
            'clock_seconds' => 520,
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'FOUL',
                    'event_subtype' => 'Personal Foul',
                    'game_team_id' => $ctx['teamB']->id,
                    'game_player_id' => $ctx['playerB1']->id,
                    'related_game_player_id' => $ctx['playerA1']->id,
                ],
                [
                    'event_role' => 'FOUL_DRAWN',
                    'event_type' => null,
                    'event_subtype' => 'Foul Drawn',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'related_game_player_id' => $ctx['playerB1']->id,
                ],
                [
                    'event_role' => 'FREE_THROW',
                    'event_type' => null,
                    'event_subtype' => 'Free Throw Made',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'shot_value' => 1,
                    'points_awarded' => 1,
                    'result' => 'MADE',
                ],
            ],
        ])
        ->assertRedirect();

    expect($ctx['teamA']->fresh()->final_score)->toBe(1);

    // 2. Missed Shot by Team A + Offensive Rebound by Team A keeps possession on Team A
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $game->id]), [
            'game_period_id' => $ctx['period']->id,
            'clock_seconds' => 505,
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MISSED',
                    'event_subtype' => 'Layup',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'shot_value' => 1,
                    'points_awarded' => 0,
                    'result' => 'MISSED',
                    'court_x' => 48.5,
                    'court_y' => 16.2,
                ],
                [
                    'event_role' => 'REBOUND',
                    'event_type' => null,
                    'event_subtype' => 'Offensive Rebound',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA2']->id,
                    'related_game_player_id' => $ctx['playerA1']->id,
                ],
            ],
        ])
        ->assertRedirect();

    expect($game->fresh()->possession_game_team_id)->toBe($ctx['teamA']->id);

    // 3. Turnover by Team A + Steal by Team B flips possession to Team B
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $game->id]), [
            'game_period_id' => $ctx['period']->id,
            'clock_seconds' => 490,
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'TURNOVER',
                    'event_subtype' => 'Bad Pass',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'related_game_player_id' => $ctx['playerB1']->id,
                ],
                [
                    'event_role' => 'STEAL',
                    'event_type' => null,
                    'event_subtype' => 'Steal',
                    'game_team_id' => $ctx['teamB']->id,
                    'game_player_id' => $ctx['playerB1']->id,
                    'related_game_player_id' => $ctx['playerA1']->id,
                ],
            ],
        ])
        ->assertRedirect();

    expect($game->fresh()->possession_game_team_id)->toBe($ctx['teamB']->id);

    // 4. Offensive Foul by Team B flips possession back to Team A
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $game->id]), [
            'game_period_id' => $ctx['period']->id,
            'clock_seconds' => 475,
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'FOUL',
                    'event_subtype' => 'Offensive Foul',
                    'game_team_id' => $ctx['teamB']->id,
                    'game_player_id' => $ctx['playerB1']->id,
                    'related_game_player_id' => $ctx['playerA1']->id,
                ],
                [
                    'event_role' => 'FOUL_DRAWN',
                    'event_type' => null,
                    'event_subtype' => 'Foul Drawn',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'related_game_player_id' => $ctx['playerB1']->id,
                ],
            ],
        ])
        ->assertRedirect();

    expect($game->fresh()->possession_game_team_id)->toBe($ctx['teamA']->id);
});
