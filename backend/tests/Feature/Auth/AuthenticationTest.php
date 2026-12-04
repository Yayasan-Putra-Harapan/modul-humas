<?php

use App\Models\User;
use Database\Seeders\AdminModulSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    (new RoleSeeder())->run();
    (new PermissionSeeder())->run();
    (new RolePermissionSeeder())->run();
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
});

test('login screen can be rendered', function () {
    $response = $this->get('/login');

    $response->assertStatus(200);
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create([
        'akses_aktif' => true,
    ]);
    $user->assignRole('admin_modul');

    $response = $this->post('/login', [
        'login' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create([
        'akses_aktif' => true,
    ]);
    $user->assignRole('admin_modul');

    $this->post('/login', [
        'login' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create([
        'akses_aktif' => true,
    ]);

    $response = $this->actingAs($user)->post('/logout');

    $this->assertGuest();
    $response->assertRedirect('/');
});

test('admin modul seeder creates default admin account idempotently and can login locally', function () {
    $this->seed(AdminModulSeeder::class);
    $this->seed(AdminModulSeeder::class);

    expect(User::where('email', 'admin.humas@yayasan.ac.id')->count())->toBe(1);

    $admin = User::where('email', 'admin.humas@yayasan.ac.id')->first();
    expect($admin->hasRole('admin_modul'))->toBeTrue()
        ->and($admin->akses_aktif)->toBeTrue();

    $response = $this->postJson('/login', [
        'login'    => 'admin.humas@yayasan.ac.id',
        'password' => '12345678',
    ]);

    $response->assertStatus(200)
        ->assertJsonPath('user.email', 'admin.humas@yayasan.ac.id');
    $this->assertAuthenticatedAs($admin);
});
