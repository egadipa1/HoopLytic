<?php

use App\Http\Controllers\BasketballTeamController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\GameReportController;
use App\Http\Controllers\LiveGameController;
use App\Http\Controllers\LiveGameLifecycleController;
use App\Http\Controllers\LiveGamePlayController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Controllers\TournamentController;
use App\Http\Middleware\EnsureTeamMembership;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

require __DIR__.'/settings.php';

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // Games Management & Live Game
        Route::get('games', [GameController::class, 'index'])->name('games.index');
        Route::get('games/create', [GameController::class, 'create'])->name('games.create');
        Route::post('games', [GameController::class, 'store'])->name('games.store');
        Route::get('games/{game}', [GameController::class, 'show'])->name('games.show');
        Route::get('games/{game}/edit', [GameController::class, 'edit'])->name('games.edit');
        Route::patch('games/{game}', [GameController::class, 'update'])->name('games.update');
        Route::delete('games/{game}', [GameController::class, 'destroy'])->name('games.destroy');

        Route::get('games/{game}/live', [LiveGameController::class, 'show'])->name('games.live');
        Route::get('games/{game}/report', [GameReportController::class, 'show'])->name('games.report');
        Route::get('games/{game}/report/export', [GameReportController::class, 'exportCsv'])->name('games.report.export');
        Route::get('shot-zone-report', [GameReportController::class, 'shotZoneReport'])->name('games.shot-zone-report');
        Route::post('games/{game}/possession', [LiveGameController::class, 'setPossession'])->name('games.possession.store');

        Route::post('games/{game}/plays', [LiveGamePlayController::class, 'store'])->name('games.plays.store');
        Route::patch('games/{game}/plays/{play}', [LiveGamePlayController::class, 'update'])->name('games.plays.update');
        Route::post('games/{game}/plays/{play}/void', [LiveGamePlayController::class, 'void'])->name('games.plays.void');

        Route::post('games/{game}/start', [LiveGameLifecycleController::class, 'start'])->name('games.start');
        Route::post('games/{game}/pause', [LiveGameLifecycleController::class, 'pause'])->name('games.pause');
        Route::post('games/{game}/resume', [LiveGameLifecycleController::class, 'resume'])->name('games.resume');
        Route::post('games/{game}/periods/end', [LiveGameLifecycleController::class, 'endPeriod'])->name('games.periods.end');
        Route::post('games/{game}/periods/next', [LiveGameLifecycleController::class, 'startNextPeriod'])->name('games.periods.next');
        Route::post('games/{game}/finish', [LiveGameLifecycleController::class, 'finish'])->name('games.finish');

        // Basketball Teams Management
        Route::get('teams', [BasketballTeamController::class, 'index'])->name('basketball-teams.index');
        Route::post('teams', [BasketballTeamController::class, 'store'])->name('basketball-teams.store');
        Route::patch('teams/{basketballTeam}', [BasketballTeamController::class, 'update'])->name('basketball-teams.update');
        Route::delete('teams/{basketballTeam}', [BasketballTeamController::class, 'destroy'])->name('basketball-teams.destroy');

        // Players Management
        Route::get('players', [PlayerController::class, 'index'])->name('players.index');
        Route::post('players', [PlayerController::class, 'store'])->name('players.store');
        Route::patch('players/{player}', [PlayerController::class, 'update'])->name('players.update');
        Route::delete('players/{player}', [PlayerController::class, 'destroy'])->name('players.destroy');

        // Tournaments Management
        Route::get('tournaments', [TournamentController::class, 'index'])->name('tournaments.index');
        Route::post('tournaments', [TournamentController::class, 'store'])->name('tournaments.store');
        Route::get('tournaments/{tournament}', [TournamentController::class, 'show'])->name('tournaments.show');
        Route::patch('tournaments/{tournament}', [TournamentController::class, 'update'])->name('tournaments.update');
        Route::delete('tournaments/{tournament}', [TournamentController::class, 'destroy'])->name('tournaments.destroy');
        Route::post('tournaments/{tournament}/participants', [TournamentController::class, 'addParticipant'])->name('tournaments.participants.store');
        Route::delete('tournaments/{tournament}/participants/{basketballTeam}', [TournamentController::class, 'removeParticipant'])->name('tournaments.participants.destroy');
        Route::post('tournaments/{tournament}/teams', [TournamentController::class, 'createParticipantTeam'])->name('tournaments.teams.store');
        Route::patch('tournaments/{tournament}/teams/{basketballTeam}', [TournamentController::class, 'updateParticipantTeam'])->name('tournaments.teams.update');
        Route::post('tournaments/{tournament}/teams/{basketballTeam}/save-regular', [TournamentController::class, 'saveParticipantForRegular'])->name('tournaments.teams.save-regular');
        Route::post('tournaments/{tournament}/teams/{basketballTeam}/players', [TournamentController::class, 'addParticipantPlayer'])->name('tournaments.teams.players.store');
        Route::delete('tournaments/{tournament}/teams/{basketballTeam}/players/{player}', [TournamentController::class, 'removeParticipantPlayer'])->name('tournaments.teams.players.destroy');

        Route::get('officials', [SectionController::class, 'officials'])->name('officials.index');
    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});
