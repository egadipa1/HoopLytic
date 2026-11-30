<?php

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('shared inertia props include the active workspace currentTeam name and no literal $currentTeam text appears', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $team->update(['name' => 'Garuda Workspace']);

    $response = $this->actingAs($user)
        ->get(route('dashboard', ['current_team' => $team->slug]));

    $response->assertOk()
        ->assertDontSee('$currentTeam')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('currentTeam.id', $team->id)
            ->where('currentTeam.name', 'Garuda Workspace')
            ->where('currentTeam.slug', $team->slug),
        );

    $this->actingAs($user)
        ->get(route('basketball-teams.index', ['current_team' => $team->slug]))
        ->assertOk()
        ->assertDontSee('$currentTeam')
        ->assertInertia(fn (Assert $page) => $page
            ->component('basketball-teams/Index')
            ->where('currentTeam.name', 'Garuda Workspace'),
        );
});

test('currentTeam name updates when switching to another workspace team', function () {
    $user = User::factory()->create();
    $firstTeam = $user->currentTeam;
    $firstTeam->update(['name' => 'Alpha Workspace']);

    $secondTeam = Team::factory()->create(['name' => 'Beta Workspace']);
    $secondTeam->members()->attach($user, ['role' => TeamRole::Owner->value]);

    // Initial team
    $this->actingAs($user)
        ->get(route('dashboard', ['current_team' => $firstTeam->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentTeam.name', 'Alpha Workspace'),
        );

    // Switch via teams.switch endpoint
    $this->actingAs($user)
        ->post(route('teams.switch', ['team' => $secondTeam->slug]))
        ->assertRedirect();

    expect($user->fresh()->current_team_id)->toBe($secondTeam->id);

    $this->actingAs($user->fresh())
        ->get(route('dashboard', ['current_team' => $secondTeam->slug]))
        ->assertOk()
        ->assertDontSee('$currentTeam')
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentTeam.id', $secondTeam->id)
            ->where('currentTeam.name', 'Beta Workspace')
            ->where('currentTeam.slug', $secondTeam->slug),
        );
});

test('pages render without error when currentTeam is null', function () {
    $user = User::factory()->create();
    $user->forceFill(['current_team_id' => null])->save();

    $this->actingAs($user->fresh())
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertDontSee('$currentTeam')
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Profile')
            ->where('currentTeam', null),
        );

    $this->actingAs($user->fresh())
        ->get(route('teams.index'))
        ->assertOk()
        ->assertDontSee('$currentTeam')
        ->assertInertia(fn (Assert $page) => $page
            ->component('teams/Index')
            ->where('currentTeam', null),
        );
});
