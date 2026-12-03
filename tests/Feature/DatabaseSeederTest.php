<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

test('every seeded demo account gets the configured demo password', function () {
    config(['app.demo_password' => 'Str0ng-Demo-Pass!']);
    $existingUser = User::factory()->create(['email' => 'real@example.com']);

    $this->seed(DatabaseSeeder::class);

    $seededUsers = User::query()->withoutGlobalScopes()->whereKeyNot($existingUser->id)->get();

    expect($seededUsers)->not->toBeEmpty()
        ->and($seededUsers->every(fn (User $user): bool => Hash::check('Str0ng-Demo-Pass!', $user->password)))->toBeTrue()
        ->and(Hash::check('password', $existingUser->fresh()->password))->toBeTrue();
});

test('the seeder uses a random strong password when none is configured', function () {
    config(['app.demo_password' => null]);

    $this->seed(DatabaseSeeder::class);

    $admin = User::query()->withoutGlobalScopes()->where('email', 'admin@example.com')->firstOrFail();

    expect(Hash::check('password', $admin->password))->toBeFalse();
});
