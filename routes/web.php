<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LiveGameController;
use App\Http\Controllers\LiveGameLifecycleController;
use App\Http\Controllers\LiveGamePlayController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Middleware\EnsureTeamMembership;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

require __DIR__.'/settings.php';

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::get('games', [SectionController::class, 'games'])->name('games.index');
        Route::get('games/{game}/live', [LiveGameController::class, 'show'])->name('games.live');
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

        Route::get('teams', [SectionController::class, 'basketballTeams'])->name('basketball-teams.index');
        Route::get('players', [SectionController::class, 'players'])->name('players.index');
        Route::get('tournaments', [SectionController::class, 'tournaments'])->name('tournaments.index');
        Route::get('officials', [SectionController::class, 'officials'])->name('officials.index');
    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});
