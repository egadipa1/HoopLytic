<?php

use App\Models\Game;
use App\Models\GameOfficial;
use App\Models\Official;

test('default game official factory produces valid temporary official', function () {
    $gameOfficial = GameOfficial::factory()->create();

    expect($gameOfficial)->toBeInstanceOf(GameOfficial::class)
        ->and($gameOfficial->id)->toBeGreaterThan(0)
        ->and($gameOfficial->game)->toBeInstanceOf(Game::class)
        ->and($gameOfficial->game_id)->toBe($gameOfficial->game->id)
        ->and($gameOfficial->official_id)->toBeNull()
        ->and($gameOfficial->isTemporary())->toBeTrue()
        ->and($gameOfficial->name_snapshot)->not->toBeEmpty()
        ->and($gameOfficial->role)->toBeIn(['Crew Chief', 'Umpire']);
});

test('default game official factory does not create master official', function () {
    GameOfficial::factory()->create();

    expect(Official::count())->toBe(0);
});

test('for official copies name and country snapshots from master official', function () {
    $official = Official::factory()->create([
        'first_name' => 'Andi',
        'last_name' => 'Pratama',
        'country' => 'Indonesia',
    ]);

    $gameOfficial = GameOfficial::factory()
        ->for($official)
        ->create();

    expect($gameOfficial->official_id)->toBe($official->id)
        ->and($gameOfficial->isTemporary())->toBeFalse()
        ->and($gameOfficial->name_snapshot)->toBe('Andi Pratama')
        ->and($gameOfficial->country_snapshot)->toBe('Indonesia');
});

test('fromOfficial copies snapshots from master official', function () {
    $official = Official::factory()->create([
        'first_name' => 'Siti',
        'last_name' => 'Rahma',
        'country' => 'Malaysia',
    ]);

    $gameOfficial = GameOfficial::factory()
        ->fromOfficial($official)
        ->create();

    expect($gameOfficial->official_id)->toBe($official->id)
        ->and($gameOfficial->name_snapshot)->toBe('Siti Rahma')
        ->and($gameOfficial->country_snapshot)->toBe('Malaysia');
});

test('explicit non-null snapshot overrides are preserved when linked to master official', function () {
    $official = Official::factory()->create([
        'first_name' => 'Master',
        'last_name' => 'Name',
        'country' => 'Indonesia',
    ]);

    $gameOfficial = GameOfficial::factory()
        ->fromOfficial($official)
        ->state([
            'name_snapshot' => 'Custom Snapshot Name',
            'country_snapshot' => 'Singapore',
            'role' => 'Umpire',
            'shirt_number' => '42',
        ])
        ->create();

    expect($gameOfficial->official_id)->toBe($official->id)
        ->and($gameOfficial->name_snapshot)->toBe('Custom Snapshot Name')
        ->and($gameOfficial->country_snapshot)->toBe('Singapore')
        ->and($gameOfficial->role)->toBe('Umpire')
        ->and($gameOfficial->shirt_number)->toBe('42');
});

test('explicit null country snapshot override is preserved when linked to master official', function () {
    $official = Official::factory()->create([
        'first_name' => 'Budi',
        'last_name' => 'Santoso',
        'country' => 'Indonesia',
    ]);

    $gameOfficial = GameOfficial::factory()
        ->fromOfficial($official)
        ->create([
            'country_snapshot' => null,
            'shirt_number' => null,
        ]);

    expect($gameOfficial->official_id)->toBe($official->id)
        ->and($gameOfficial->name_snapshot)->toBe('Budi Santoso')
        ->and($gameOfficial->country_snapshot)->toBeNull()
        ->and($gameOfficial->shirt_number)->toBeNull();
});

test('snapshot remains independent after master official is updated', function () {
    $official = Official::factory()->create([
        'first_name' => 'Original',
        'last_name' => 'Official',
        'country' => 'Indonesia',
    ]);

    $gameOfficial = GameOfficial::factory()
        ->fromOfficial($official)
        ->create();

    $official->update([
        'first_name' => 'Updated',
        'last_name' => 'Name',
        'country' => 'Thailand',
    ]);

    $fresh = GameOfficial::find($gameOfficial->id);

    expect($fresh->name_snapshot)->toBe('Original Official')
        ->and($fresh->country_snapshot)->toBe('Indonesia');
});

test('temporary state sets official_id to null without creating master official', function () {
    $gameOfficial = GameOfficial::factory()
        ->temporary()
        ->create();

    expect($gameOfficial->official_id)->toBeNull()
        ->and($gameOfficial->isTemporary())->toBeTrue()
        ->and(Official::count())->toBe(0);
});

test('role state accepts custom role string', function () {
    $gameOfficial = GameOfficial::factory()
        ->role('Table Official')
        ->create();

    expect($gameOfficial->role)->toBe('Table Official');
});

test('crewChief and umpire states set expected roles', function () {
    $game = Game::factory()->create();

    $crewChief = GameOfficial::factory()->for($game)->crewChief()->create();
    $umpire = GameOfficial::factory()->for($game)->umpire()->create();

    expect($crewChief->role)->toBe('Crew Chief')
        ->and($umpire->role)->toBe('Umpire');
});

test('make does not persist game official and uses existing persisted game', function () {
    $game = Game::factory()->create();

    $gameOfficial = GameOfficial::factory()
        ->for($game)
        ->make();

    expect($gameOfficial->exists)->toBeFalse()
        ->and($gameOfficial->game_id)->toBe($game->id)
        ->and(GameOfficial::count())->toBe(0)
        ->and(Game::count())->toBe(1);
});

test('for unsaved game with make throws invalid argument exception without creating replacement game', function () {
    $unsavedGame = Game::factory()->make();

    expect(fn () => GameOfficial::factory()->for($unsavedGame)->make())
        ->toThrow(InvalidArgumentException::class, 'GameOfficialFactory::for() requires a persisted Game model with a valid id.');

    expect(Game::count())->toBe(0)
        ->and(GameOfficial::count())->toBe(0);
});

test('for unsaved game with create throws invalid argument exception without creating replacement game', function () {
    $unsavedGame = Game::factory()->make();

    expect(fn () => GameOfficial::factory()->for($unsavedGame)->create())
        ->toThrow(InvalidArgumentException::class, 'GameOfficialFactory::for() requires a persisted Game model with a valid id.');

    expect(Game::count())->toBe(0)
        ->and(GameOfficial::count())->toBe(0);
});

test('a single game can have multiple game officials combining master and temporary officials', function () {
    $game = Game::factory()->create();
    $masterOfficial = Official::factory()->create([
        'first_name' => 'Rudi',
        'last_name' => 'Hartono',
    ]);

    $official1 = GameOfficial::factory()->for($game)->fromOfficial($masterOfficial)->crewChief()->create();
    $official2 = GameOfficial::factory()->for($game)->temporary()->umpire()->create();
    $official3 = GameOfficial::factory()->for($game)->temporary()->umpire()->create();

    expect($game->gameOfficials)->toHaveCount(3)
        ->and($official1->official_id)->toBe($masterOfficial->id)
        ->and($official2->official_id)->toBeNull()
        ->and($official3->official_id)->toBeNull();
});
