<?php

use App\Enums\TournamentStatus;
use App\Models\BasketballTeam;
use App\Models\Tournament;
use App\Models\TournamentBasketballTeam;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

test('tournament factory creates tournament with valid owner user', function () {
    $tournament = Tournament::factory()->create();

    expect($tournament)->toBeInstanceOf(Tournament::class)
        ->and($tournament->id)->toBeGreaterThan(0)
        ->and($tournament->creator)->toBeInstanceOf(User::class)
        ->and($tournament->created_by)->toBe($tournament->creator->id)
        ->and($tournament->name)->not->toBeEmpty()
        ->and($tournament->status)->toBe(TournamentStatus::Draft)
        ->and($tournament->start_date)->not->toBeNull()
        ->and($tournament->end_date)->not->toBeNull()
        ->and($tournament->end_date->greaterThanOrEqualTo($tournament->start_date))->toBeTrue();
});

test('a single user can own multiple tournaments via factory', function () {
    $user = User::factory()->create();

    $tournaments = Tournament::factory()
        ->count(3)
        ->for($user, 'creator')
        ->create();

    expect($tournaments)->toHaveCount(3)
        ->and($user->tournaments)->toHaveCount(3);

    foreach ($tournaments as $tournament) {
        expect($tournament->created_by)->toBe($user->id);
    }
});

test('tournament factory supports status states', function () {
    $user = User::factory()->create();

    $draft = Tournament::factory()->for($user, 'creator')->draft()->create();
    $ongoing = Tournament::factory()->for($user, 'creator')->ongoing()->create();
    $completed = Tournament::factory()->for($user, 'creator')->completed()->create();
    $archived = Tournament::factory()->for($user, 'creator')->archived()->create();

    expect($draft->status)->toBe(TournamentStatus::Draft)
        ->and($ongoing->status)->toBe(TournamentStatus::Ongoing)
        ->and($completed->status)->toBe(TournamentStatus::Completed)
        ->and($archived->status)->toBe(TournamentStatus::Archived);
});

test('tournament supports soft delete', function () {
    $tournament = Tournament::factory()->create();

    $tournament->delete();

    expect($tournament->trashed())->toBeTrue()
        ->and(Tournament::find($tournament->id))->toBeNull()
        ->and(Tournament::withTrashed()->find($tournament->id))->not->toBeNull();
});

test('tournament basketball team factory make produces valid foreign keys and matching owner', function () {
    $registration = TournamentBasketballTeam::factory()->make();

    expect($registration)->toBeInstanceOf(TournamentBasketballTeam::class)
        ->and($registration->exists)->toBeFalse()
        ->and($registration->tournament_id)->not->toBeNull()
        ->and($registration->basketball_team_id)->not->toBeNull()
        ->and($registration->tournament)->toBeInstanceOf(Tournament::class)
        ->and($registration->basketballTeam)->toBeInstanceOf(BasketballTeam::class)
        ->and($registration->tournament->created_by)->toBe($registration->basketballTeam->user_id)
        ->and($registration->status)->toBe('ACTIVE');
});

test('tournament basketball team factory make with for tournament produces matching owner', function () {
    $owner = User::factory()->create();
    $tournament = Tournament::factory()->for($owner, 'creator')->create();

    $registration = TournamentBasketballTeam::factory()
        ->for($tournament)
        ->make();

    expect($registration->exists)->toBeFalse()
        ->and($registration->tournament_id)->toBe($tournament->id)
        ->and($registration->basketball_team_id)->not->toBeNull()
        ->and($registration->basketballTeam->user_id)->toBe($owner->id);
});

test('tournament basketball team factory make with for basketball team produces matching owner', function () {
    $owner = User::factory()->create();
    $team = BasketballTeam::factory()->for($owner)->create();

    $registration = TournamentBasketballTeam::factory()
        ->for($team)
        ->make();

    expect($registration->exists)->toBeFalse()
        ->and($registration->basketball_team_id)->toBe($team->id)
        ->and($registration->tournament_id)->not->toBeNull()
        ->and($registration->tournament->created_by)->toBe($owner->id);
});

test('tournament basketball team factory creates valid registration with matching owner by default', function () {
    $registration = TournamentBasketballTeam::factory()->create();

    expect($registration)->toBeInstanceOf(TournamentBasketballTeam::class)
        ->and($registration->id)->toBeGreaterThan(0)
        ->and($registration->tournament)->toBeInstanceOf(Tournament::class)
        ->and($registration->basketballTeam)->toBeInstanceOf(BasketballTeam::class)
        ->and($registration->tournament_id)->toBe($registration->tournament->id)
        ->and($registration->basketball_team_id)->toBe($registration->basketballTeam->id)
        ->and($registration->tournament->created_by)->toBe($registration->basketballTeam->user_id)
        ->and($registration->status)->toBe('ACTIVE')
        ->and($registration->registered_at)->not->toBeNull();
});

test('for tournament creates basketball team with the same owner', function () {
    $owner = User::factory()->create();
    $tournament = Tournament::factory()->for($owner, 'creator')->create();

    $registration = TournamentBasketballTeam::factory()
        ->for($tournament)
        ->create();

    expect($registration->tournament_id)->toBe($tournament->id)
        ->and($registration->tournament->created_by)->toBe($owner->id)
        ->and($registration->basketballTeam->user_id)->toBe($owner->id);
});

test('for basketball team creates tournament with the same owner', function () {
    $owner = User::factory()->create();
    $team = BasketballTeam::factory()->for($owner)->create();

    $registration = TournamentBasketballTeam::factory()
        ->for($team)
        ->create();

    expect($registration->basketball_team_id)->toBe($team->id)
        ->and($registration->basketballTeam->user_id)->toBe($owner->id)
        ->and($registration->tournament->created_by)->toBe($owner->id);
});

test('for tournament and for team with same owner succeeds', function () {
    $owner = User::factory()->create();
    $tournament = Tournament::factory()->for($owner, 'creator')->create();
    $team = BasketballTeam::factory()->for($owner)->create();

    $registration = TournamentBasketballTeam::factory()
        ->for($tournament)
        ->for($team)
        ->create();

    expect($registration->tournament_id)->toBe($tournament->id)
        ->and($registration->basketball_team_id)->toBe($team->id)
        ->and($registration->tournament->created_by)->toBe($owner->id)
        ->and($registration->basketballTeam->user_id)->toBe($owner->id);
});

test('for tournament and for other users team preserves distinct owners for negative fixtures', function () {
    $tournamentOwner = User::factory()->create();
    $teamOwner = User::factory()->create();
    $tournament = Tournament::factory()->for($tournamentOwner, 'creator')->create();
    $otherTeam = BasketballTeam::factory()->for($teamOwner)->create();

    $registration = TournamentBasketballTeam::factory()
        ->for($tournament)
        ->for($otherTeam)
        ->create();

    expect($registration->tournament_id)->toBe($tournament->id)
        ->and($registration->basketball_team_id)->toBe($otherTeam->id)
        ->and($registration->tournament->created_by)->toBe($tournamentOwner->id)
        ->and($registration->basketballTeam->user_id)->toBe($teamOwner->id)
        ->and($registration->tournament->created_by)->not->toBe($registration->basketballTeam->user_id);
});

test('a single tournament can have multiple basketball teams registered', function () {
    $user = User::factory()->create();
    $tournament = Tournament::factory()->for($user, 'creator')->create();
    $teams = BasketballTeam::factory()->count(4)->for($user)->create();

    foreach ($teams as $team) {
        TournamentBasketballTeam::factory()
            ->for($tournament)
            ->for($team)
            ->create();
    }

    expect($tournament->tournamentBasketballTeams)->toHaveCount(4)
        ->and($tournament->basketballTeams)->toHaveCount(4);
});

test('a single basketball team can participate in multiple tournaments', function () {
    $user = User::factory()->create();
    $team = BasketballTeam::factory()->for($user)->create();
    $tournaments = Tournament::factory()->count(3)->for($user, 'creator')->create();

    foreach ($tournaments as $tournament) {
        TournamentBasketballTeam::factory()
            ->for($tournament)
            ->for($team)
            ->create();
    }

    expect($team->tournamentRegistrations)->toHaveCount(3)
        ->and($team->tournaments)->toHaveCount(3);
});

test('same basketball team cannot be registered twice in the same tournament', function () {
    $user = User::factory()->create();
    $tournament = Tournament::factory()->for($user, 'creator')->create();
    $team = BasketballTeam::factory()->for($user)->create();

    TournamentBasketballTeam::factory()
        ->for($tournament)
        ->for($team)
        ->create();

    expect(fn () => TournamentBasketballTeam::factory()
        ->for($tournament)
        ->for($team)
        ->create()
    )->toThrow(UniqueConstraintViolationException::class);
});

test('tournament basketball team factory defaults to active status and matches active scope', function () {
    $registration = TournamentBasketballTeam::factory()->active()->create();

    expect($registration->status)->toBe('ACTIVE')
        ->and(TournamentBasketballTeam::active()->whereKey($registration->id)->exists())->toBeTrue();
});

test('tournament and registration foreign keys and relationships persist in postgresql', function () {
    $user = User::factory()->create();
    $tournament = Tournament::factory()->for($user, 'creator')->ongoing()->create();
    $team = BasketballTeam::factory()->for($user)->create();
    $registration = TournamentBasketballTeam::factory()
        ->for($tournament)
        ->for($team)
        ->create();

    $freshTournament = Tournament::with(['creator', 'basketballTeams'])->find($tournament->id);
    $freshRegistration = TournamentBasketballTeam::with(['tournament', 'basketballTeam'])->find($registration->id);

    expect($freshTournament)->not->toBeNull()
        ->and($freshTournament->created_by)->toBe($user->id)
        ->and($freshTournament->status)->toBe(TournamentStatus::Ongoing)
        ->and($freshTournament->basketballTeams->pluck('id')->all())->toBe([$team->id])
        ->and($freshRegistration)->not->toBeNull()
        ->and($freshRegistration->tournament_id)->toBe($tournament->id)
        ->and($freshRegistration->basketball_team_id)->toBe($team->id);
});
