<?php

use App\Enums\GameMode;
use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;

test('default make produces a regular game with valid creator', function () {
    $game = Game::factory()->make();

    expect($game)->toBeInstanceOf(Game::class)
        ->and($game->exists)->toBeFalse()
        ->and($game->created_by)->not->toBeNull()
        ->and($game->game_mode)->toBe(GameMode::Regular)
        ->and($game->status)->toBe(GameStatus::Draft)
        ->and($game->tournament_id)->toBeNull()
        ->and($game->possession_game_team_id)->toBeNull();
});

test('default create produces a regular game persisted in postgresql', function () {
    $game = Game::factory()->create();

    expect($game)->toBeInstanceOf(Game::class)
        ->and($game->id)->toBeGreaterThan(0)
        ->and($game->creator)->toBeInstanceOf(User::class)
        ->and($game->created_by)->toBe($game->creator->id)
        ->and($game->game_mode)->toBe(GameMode::Regular)
        ->and($game->status)->toBe(GameStatus::Draft)
        ->and($game->tournament_id)->toBeNull();

    $fresh = Game::find($game->id);
    expect($fresh)->not->toBeNull()
        ->and($fresh->created_by)->toBe($game->created_by);
});

test('regular game does not have a tournament', function () {
    $game = Game::factory()->regular()->create();

    expect($game->game_mode)->toBe(GameMode::Regular)
        ->and($game->tournament_id)->toBeNull()
        ->and($game->tournament)->toBeNull()
        ->and($game->isRegular())->toBeTrue()
        ->and($game->isTournament())->toBeFalse();
});

test('tournament game with provided tournament has consistent owner', function () {
    $owner = User::factory()->create();
    $tournament = Tournament::factory()->for($owner, 'creator')->create();

    $game = Game::factory()->tournament($tournament)->create();

    expect($game->game_mode)->toBe(GameMode::Tournament)
        ->and($game->tournament_id)->toBe($tournament->id)
        ->and($game->created_by)->toBe($owner->id)
        ->and($game->isTournament())->toBeTrue()
        ->and($game->isRegular())->toBeFalse();
});

test('tournament game without argument creates a valid tournament and single user', function () {
    $game = Game::factory()->tournament()->create();

    expect($game->game_mode)->toBe(GameMode::Tournament)
        ->and($game->tournament_id)->not->toBeNull()
        ->and($game->tournament)->toBeInstanceOf(Tournament::class)
        ->and($game->created_by)->toBe($game->tournament->created_by)
        ->and(User::count())->toBe(1);
});

test('tournament game without argument respects explicit creator via for()', function () {
    $user = User::factory()->create();

    $game = Game::factory()->for($user, 'creator')->tournament()->create();

    expect($game->created_by)->toBe($user->id)
        ->and($game->tournament->created_by)->toBe($user->id)
        ->and(User::count())->toBe(1);
});

test('tournament game make does not persist game record', function () {
    $game = Game::factory()->tournament()->make();

    expect($game->exists)->toBeFalse()
        ->and($game->game_mode)->toBe(GameMode::Tournament)
        ->and($game->tournament_id)->not->toBeNull()
        ->and($game->created_by)->toBe($game->tournament->created_by)
        ->and(Game::count())->toBe(0);
});

test('tournament game owner aligns with tournament creator', function () {
    $owner = User::factory()->create();
    $tournament = Tournament::factory()->for($owner, 'creator')->create();

    $game = Game::factory()->tournament($tournament)->create();

    expect($game->created_by)->toBe($tournament->created_by)
        ->and($game->created_by)->toBe($owner->id);
});

test('explicit owner override is preserved on tournament game regardless of call order', function () {
    $tournamentOwner = User::factory()->create();
    $differentUser = User::factory()->create();
    $tournament = Tournament::factory()->for($tournamentOwner, 'creator')->create();

    $gameStateAfter = Game::factory()
        ->tournament($tournament)
        ->state(['created_by' => $differentUser->id])
        ->create();

    $gameStateBefore = Game::factory()
        ->state(['created_by' => $differentUser->id])
        ->tournament($tournament)
        ->create();

    $gameForBefore = Game::factory()
        ->for($differentUser, 'creator')
        ->tournament($tournament)
        ->create();

    $gameForAfter = Game::factory()
        ->tournament($tournament)
        ->for($differentUser, 'creator')
        ->create();

    foreach ([$gameStateAfter, $gameStateBefore, $gameForBefore, $gameForAfter] as $game) {
        expect($game->tournament_id)->toBe($tournament->id)
            ->and($game->created_by)->toBe($differentUser->id)
            ->and($game->created_by)->not->toBe($tournamentOwner->id);
    }
});

test('all game status states work correctly', function () {
    $user = User::factory()->create();

    $draft = Game::factory()->for($user, 'creator')->draft()->create();
    $ready = Game::factory()->for($user, 'creator')->ready()->create();
    $live = Game::factory()->for($user, 'creator')->live()->create();
    $paused = Game::factory()->for($user, 'creator')->paused()->create();
    $finished = Game::factory()->for($user, 'creator')->finished()->create();
    $cancelled = Game::factory()->for($user, 'creator')->cancelled()->create();

    expect($draft->status)->toBe(GameStatus::Draft)
        ->and($ready->status)->toBe(GameStatus::Ready)
        ->and($live->status)->toBe(GameStatus::Live)
        ->and($live->started_at)->not->toBeNull()
        ->and($paused->status)->toBe(GameStatus::Paused)
        ->and($paused->started_at)->not->toBeNull()
        ->and($finished->status)->toBe(GameStatus::Finished)
        ->and($finished->started_at)->not->toBeNull()
        ->and($finished->finished_at)->not->toBeNull()
        ->and($cancelled->status)->toBe(GameStatus::Cancelled);
});

test('default game configuration matches migration defaults', function () {
    $game = Game::factory()->create();

    expect($game->periods_count)->toBe(1)
        ->and($game->period_duration_seconds)->toBe(600)
        ->and($game->target_score)->toBe(21)
        ->and($game->overtime_target_points)->toBe(2)
        ->and($game->is_overtime)->toBeFalse()
        ->and($game->timeout_limit)->toBe(1)
        ->and($game->coach_enabled)->toBeFalse()
        ->and($game->current_period_number)->toBe(1)
        ->and($game->clock_remaining_seconds)->toBe(600)
        ->and($game->clock_running)->toBeFalse()
        ->and($game->clock_updated_at)->toBeNull()
        ->and($game->possession_game_team_id)->toBeNull()
        ->and($game->started_at)->toBeNull()
        ->and($game->finished_at)->toBeNull();
});

test('possession game team id is null by default', function () {
    $game = Game::factory()->create();

    expect($game->possession_game_team_id)->toBeNull()
        ->and($game->possessionGameTeam)->toBeNull();
});

test('factory does not automatically create game teams', function () {
    $game = Game::factory()->create();

    expect($game->gameTeams)->toHaveCount(0)
        ->and($game->teamA)->toBeNull()
        ->and($game->teamB)->toBeNull();
});

test('multiple games can be created for the same user', function () {
    $user = User::factory()->create();

    $games = Game::factory()
        ->count(3)
        ->for($user, 'creator')
        ->create();

    expect($games)->toHaveCount(3)
        ->and($user->games)->toHaveCount(3);

    foreach ($games as $game) {
        expect($game->created_by)->toBe($user->id);
    }
});

test('multiple games can belong to the same tournament', function () {
    $owner = User::factory()->create();
    $tournament = Tournament::factory()->for($owner, 'creator')->create();

    $game1 = Game::factory()->tournament($tournament)->create();
    $game2 = Game::factory()->tournament($tournament)->create();

    expect($game1->tournament_id)->toBe($tournament->id)
        ->and($game2->tournament_id)->toBe($tournament->id)
        ->and($game1->id)->not->toBe($game2->id)
        ->and($tournament->games)->toHaveCount(2);
});
