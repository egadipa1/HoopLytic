<?php

use App\Models\Game;
use App\Models\GamePeriod;
use App\Models\GamePlay;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use App\Models\User;
use App\Services\PossessionService;
use App\Services\StatisticsCalculator;
use Inertia\Testing\AssertableInertia as Assert;

function createAnalyticsGameContext(): array
{
    $user = User::factory()->create();
    $workspace = $user->currentTeam;

    $game = Game::factory()->live()->create([
        'team_id' => $workspace->id,
        'created_by' => $user->id,
        'competition_name' => 'Analytics Cup',
        'current_period_number' => 1,
        'period_duration_seconds' => 600,
        'clock_remaining_seconds' => 540,
    ]);

    $teamA = GameTeam::factory()->for($game)->sideA()->create([
        'team_name_snapshot' => 'Jakarta, "Alpha"',
        'short_name_snapshot' => 'JKT',
    ]);
    $teamB = GameTeam::factory()->for($game)->sideB()->create([
        'team_name_snapshot' => 'Bandung Beta',
        'short_name_snapshot' => 'BDG',
    ]);

    $playerA1 = GamePlayer::factory()->for($teamA)->create([
        'player_name_snapshot' => 'Andi',
        'jersey_number_snapshot' => 7,
        'is_starter' => true,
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
        period: $period,
        clockSeconds: 540,
    );

    return compact('user', 'workspace', 'game', 'teamA', 'teamB', 'playerA1', 'playerA2', 'playerB1', 'period');
}

test('statistics calculator classifies all 7 court zones accurately', function () {
    $calc = app(StatisticsCalculator::class);

    expect($calc->classifyShotZone(50.0, 14.0))->toBe('Restricted Area')
        ->and($calc->classifyShotZone(40.0, 30.0))->toBe('Left Paint')
        ->and($calc->classifyShotZone(60.0, 30.0))->toBe('Right Paint')
        ->and($calc->classifyShotZone(20.0, 30.0))->toBe('Left Wing')
        ->and($calc->classifyShotZone(80.0, 30.0))->toBe('Right Wing')
        ->and($calc->classifyShotZone(50.0, 48.0))->toBe('Top of Key')
        ->and($calc->classifyShotZone(50.0, 75.0))->toBe('Beyond Arc');
});

test('live statistics and shot chart analytics update automatically after record, update, and void without double counting', function () {
    $ctx = createAnalyticsGameContext();
    $slug = $ctx['workspace']->slug;
    $game = $ctx['game'];

    // Empty state on initial load
    $this->actingAs($ctx['user'])
        ->get(route('games.live', ['current_team' => $slug, 'game' => $game->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('statistics.teams.A.stats.pts', 0)
            ->where('shotChart.summary.total_located_shots', 0)
            ->where('shotChart.summary.most_attempted_zone', null)
            ->where('shotChart.summary.highest_fg_pct_zone', null)
            ->has('shotChart.zones', 7),
        );

    // 1. Record MADE 2PT Beyond Arc with Assist
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $game->id]), [
            'game_period_id' => $ctx['period']->id,
            'clock_seconds' => 520,
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MADE',
                    'event_subtype' => 'Jump Shot',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'shot_value' => 2,
                    'points_awarded' => 2,
                    'result' => 'MADE',
                    'court_x' => 50.0,
                    'court_y' => 75.0,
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

    $play1 = GamePlay::query()->where('game_id', $game->id)->latest('id')->firstOrFail();

    // 2. Record MISSED shot without coordinates + Defensive Rebound
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $game->id]), [
            'game_period_id' => $ctx['period']->id,
            'clock_seconds' => 500,
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MISSED',
                    'event_subtype' => 'Layup',
                    'game_team_id' => $ctx['teamB']->id,
                    'game_player_id' => $ctx['playerB1']->id,
                    'shot_value' => 1,
                    'points_awarded' => 0,
                    'result' => 'MISSED',
                    'court_x' => null,
                    'court_y' => null,
                ],
                [
                    'event_role' => 'REBOUND',
                    'event_type' => null,
                    'event_subtype' => 'Defensive Rebound',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'related_game_player_id' => $ctx['playerB1']->id,
                ],
            ],
        ])
        ->assertRedirect();

    $play2 = GamePlay::query()->where('game_id', $game->id)->latest('id')->firstOrFail();

    // Verify immediate sync on live endpoint
    $this->actingAs($ctx['user'])
        ->get(route('games.live', ['current_team' => $slug, 'game' => $game->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('statistics.teams.A.stats.pts', 2)
            ->where('statistics.teams.A.stats.ast', 1)
            ->where('statistics.teams.A.stats.dreb', 1)
            ->where('statistics.teams.B.stats.fga', 1)
            ->where('shotChart.summary.total_located_shots', 1)
            ->where('shotChart.summary.unlocated_shots_count', 1)
            ->where('shotChart.summary.total_located_points', 2)
            ->where('shotChart.summary.most_attempted_zone', 'Beyond Arc')
            ->where('shotChart.summary.highest_fg_pct_zone', 'Beyond Arc'),
        );

    // 3. Update play1 from 2PT Beyond Arc to 1PT Restricted Area (operator-chosen points = 1)
    $this->actingAs($ctx['user'])
        ->patch(route('games.plays.update', ['current_team' => $slug, 'game' => $game->id, 'play' => $play1->id]), [
            'correction_reason' => 'Corrected shot location & value',
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MADE',
                    'event_subtype' => 'Layup',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'shot_value' => 1,
                    'points_awarded' => 1,
                    'result' => 'MADE',
                    'court_x' => 50.0,
                    'court_y' => 14.0,
                ],
            ],
        ])
        ->assertRedirect();

    $this->actingAs($ctx['user'])
        ->get(route('games.live', ['current_team' => $slug, 'game' => $game->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('statistics.teams.A.stats.pts', 1)
            ->where('statistics.teams.A.stats.ast', 0)
            ->where('shotChart.summary.total_located_points', 1)
            ->where('shotChart.summary.most_attempted_zone', 'Restricted Area')
            ->where('shotChart.zones.0.zone', 'Restricted Area')
            ->where('shotChart.zones.0.fgm', 1)
            ->where('shotChart.zones.0.points', 1)
            ->where('shotChart.zones.6.zone', 'Beyond Arc')
            ->where('shotChart.zones.6.fga', 0),
        );

    // 4. Void play1 -> score & located shots return to 0
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.void', ['current_team' => $slug, 'game' => $game->id, 'play' => $play1->id]), [
            'correction_reason' => 'Duplicate entry',
        ])
        ->assertRedirect();

    $this->actingAs($ctx['user'])
        ->get(route('games.live', ['current_team' => $slug, 'game' => $game->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('statistics.teams.A.stats.pts', 0)
            ->where('shotChart.summary.total_located_shots', 0)
            ->where('shotChart.summary.unlocated_shots_count', 1),
        );
});

test('statistics report page, shot chart filters, csv exports, and workspace authorization work accurately', function () {
    $ctx = createAnalyticsGameContext();
    $slug = $ctx['workspace']->slug;
    $game = $ctx['game'];
    $otherUser = User::factory()->create();

    // Record 2 located shots by different teams/players
    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $game->id]), [
            'game_period_id' => $ctx['period']->id,
            'clock_seconds' => 520,
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MADE',
                    'event_subtype' => 'Jump Shot',
                    'game_team_id' => $ctx['teamA']->id,
                    'game_player_id' => $ctx['playerA1']->id,
                    'shot_value' => 2,
                    'points_awarded' => 2,
                    'result' => 'MADE',
                    'court_x' => 50.0,
                    'court_y' => 75.0,
                ],
            ],
        ])
        ->assertRedirect();

    $this->actingAs($ctx['user'])
        ->post(route('games.plays.store', ['current_team' => $slug, 'game' => $game->id]), [
            'game_period_id' => $ctx['period']->id,
            'clock_seconds' => 500,
            'events' => [
                [
                    'event_role' => 'PRIMARY',
                    'event_type' => 'MISSED',
                    'event_subtype' => 'Jump Shot',
                    'game_team_id' => $ctx['teamB']->id,
                    'game_player_id' => $ctx['playerB1']->id,
                    'shot_value' => 1,
                    'points_awarded' => 0,
                    'result' => 'MISSED',
                    'court_x' => 40.0,
                    'court_y' => 30.0,
                ],
            ],
        ])
        ->assertRedirect();

    // Render Report page
    $this->actingAs($ctx['user'])
        ->get(route('games.report', ['current_team' => $slug, 'game' => $game->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('games/Report')
            ->where('shotChart.summary.total_located_shots', 2)
            ->where('shotChart.summary.made_located_shots', 1)
            ->where('shotChart.summary.missed_located_shots', 1)
            ->where('shotChart.summary.overall_fg_pct', 50),
        );

    // Filter by Team A
    $this->actingAs($ctx['user'])
        ->get(route('games.report', ['current_team' => $slug, 'game' => $game->id, 'team_id' => $ctx['teamA']->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('shotChart.summary.total_located_shots', 1)
            ->where('shotChart.summary.overall_fg_pct', 100),
        );

    // CSV Exports (all 4 types)
    foreach (['team-statistics', 'player-box-score', 'zone-statistics', 'shot-data'] as $type) {
        $res = $this->actingAs($ctx['user'])
            ->get(route('games.report.export', ['current_team' => $slug, 'game' => $game->id, 'type' => $type]));

        $res->assertOk();
        expect($res->headers->get('content-type'))->toContain('text/csv');

        $content = $res->streamedContent();
        expect($content)->not->toBeEmpty();

        if ($type === 'shot-data') {
            expect($content)->toContain('Beyond Arc')
                ->and($content)->toContain('Left Paint')
                ->and($content)->toContain('"Jakarta, ""Alpha"""');
        }
    }

    // Outsider cannot view report or export CSV
    $this->actingAs($otherUser)
        ->get(route('games.report', ['current_team' => $otherUser->currentTeam->slug, 'game' => $game->id]))
        ->assertForbidden();

    $this->actingAs($otherUser)
        ->get(route('games.report.export', ['current_team' => $otherUser->currentTeam->slug, 'game' => $game->id, 'type' => 'shot-data']))
        ->assertForbidden();
});
