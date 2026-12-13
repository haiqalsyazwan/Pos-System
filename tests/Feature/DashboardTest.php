<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users without dashboard permission are forbidden', function () {
    $this->seed(RolePermissionSeeder::class);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertForbidden();
});

test('verified staff with dashboard permission can visit the dashboard', function (string $role) {
    $this->seed(RolePermissionSeeder::class);

    $user = User::factory()->create();
    $user->assignRole($role);

    $this->actingAs($user)->get(route('dashboard'))->assertOk();
})->with(['Admin', 'Manager', 'Cashier']);
