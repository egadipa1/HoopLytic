<?php

use App\Http\Controllers\DashboardController;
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
        Route::get('teams', [SectionController::class, 'basketballTeams'])->name('basketball-teams.index');
        Route::get('players', [SectionController::class, 'players'])->name('players.index');
        Route::get('tournaments', [SectionController::class, 'tournaments'])->name('tournaments.index');
        Route::get('officials', [SectionController::class, 'officials'])->name('officials.index');
    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});
