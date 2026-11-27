<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

function userWithRole(Role|int $role): User
{
    return User::factory()->create(['role_id' => (string) ($role instanceof Role ? $role->value : $role)]);
}

dataset('roles', [
    'host' => [Role::Host, true, true],
    'admin' => [Role::Admin, true, false],
    'leader' => [Role::Leader, false, false],
    'examiner' => [Role::Examiner, false, false],
]);

test('role ids map to the roles table rows', function () {
    foreach (Role::cases() as $role) {
        expect(\App\Models\Role::find($role->value)?->name)->toBe($role->label());
    }
});

test('role helpers follow the role truth table', function (Role $role, bool $admin, bool $host) {
    $user = userWithRole($role);

    expect($user->hasRole($role))->toBeTrue()
        ->and($user->hasRole(...array_filter(Role::cases(), fn (Role $r) => $r !== $role)))->toBeFalse()
        ->and($user->isAdmin())->toBe($admin)
        ->and($user->isHost())->toBe($host);
})->with('roles');

test('a user without a known role has no privileges', function (int $roleId) {
    $user = userWithRole($roleId);

    expect($user->isAdmin())->toBeFalse()->and($user->isHost())->toBeFalse();
})->with([0, 99]);

test('gates match the role', function (Role $role, bool $admin, bool $host) {
    $user = userWithRole($role);

    expect(Gate::forUser($user)->allows('manage-exam'))->toBe($admin)
        ->and(Gate::forUser($user)->allows('manage-users'))->toBe($host);
})->with('roles');

test('the dashboard renders for every role', function (Role $role, bool $admin, bool $host) {
    $response = $this->actingAs(userWithRole($role))->get('/dashboard')->assertOk();

    expect(str_contains($response->getContent(), route('users.index')))->toBe($host);
})->with('roles');

test('a role id with no row has no read access', function () {
    $this->actingAs(userWithRole(99))->get('/dashboard')->assertForbidden();
});

test('guards let through only the matching roles', function (Role $role, bool $admin, bool $host) {
    $user = userWithRole($role);

    $this->actingAs($user)->get('/users/create')->{$host ? 'assertOk' : 'assertForbidden'}();
})->with('roles');
