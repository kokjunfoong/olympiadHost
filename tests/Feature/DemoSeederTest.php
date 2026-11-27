<?php

use App\Models\Option;
use App\Models\User;
use Database\Seeders\DemoSeeder;

test('the demo seeder builds a usable sample olympiad', function () {
    $this->seed(DemoSeeder::class);

    expect(User::where('email', 'host@demo.test')->first()->isHost())->toBeTrue()
        ->and(User::count())->toBe(13)
        ->and(Option::where('name', 'Accept')->first()->votes)->toBe(2);

    $this->actingAs(User::where('email', 'leader.mys@demo.test')->first())
        ->get('/dashboard')->assertOk();
});
