<?php

use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

test('register creates user and returns token', function () {
    $response = $this->postJson('/api/auth/register', [
        'name' => 'Test User',
        'email' => 'TEST@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['user' => ['id', 'name', 'email'], 'token']);

    expect(User::where('email', 'test@example.com')->exists())->toBeTrue();

    $this->assertDatabaseCount('personal_access_tokens', 1);
});

test('login returns token and me/logout work', function () {
    $user = User::factory()->create(['password' => 'password123']);

    $login = $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
    ]);

    $login->assertOk()->assertJsonStructure(['user', 'token']);
    $token = $login->json('token');

    $this->getJson('/api/auth/me')->assertUnauthorized();

    $this->withToken($token)->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('user.email', $user->email);

    $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

    $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
});

test('login rejects bad credentials', function () {
    User::factory()->create(['email' => 'a@example.com', 'password' => 'password123']);

    $this->postJson('/api/auth/login', [
        'email' => 'a@example.com',
        'password' => 'wrong-password',
    ])->assertUnauthorized()->assertJsonPath('message', 'Invalid credentials.');
});

test('each project role can login and logout', function (string $role) {
    $this->seed(RolePermissionSeeder::class);

    $owner = User::factory()->create(['password' => 'password123']);
    $project = Project::factory()->create(['created_by' => $owner->id]);

    $user = User::factory()->create(['password' => 'password123']);
    ProjectMember::create([
        'project_id' => $project->id,
        'user_id' => $user->id,
        'role_id' => Role::where('name', $role)->firstOrFail()->id,
    ]);

    $token = $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
    ])->assertOk()->json('token');

    $this->withToken($token)->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('user.email', $user->email);

    $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

    $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();

    expect(Role::where('name', $role)->exists())->toBeTrue();
})->with(['owner', 'manager', 'member', 'viewer']);

test('user search needs auth, matches name only and never returns emails', function () {
    $this->getJson('/api/users/search?q=alice')->assertUnauthorized();

    $user = User::factory()->create(['name' => 'Alice Worker', 'email' => 'alice@example.com']);
    $token = $user->createToken('test');

    $this->withToken($token)->getJson('/api/users/search?q=a')->assertStatus(400);

    $this->withToken($token)->getJson('/api/users/search?q=aliCe')
        ->assertOk()
        ->assertJsonFragment(['name' => 'Alice Worker'])
        ->assertJsonMissing(['email' => 'alice@example.com']);

    $this->withToken($token)->getJson('/api/users/search?q=example.com')
        ->assertOk()
        ->assertJsonCount(0, 'users');
});

test('logout revokes only the current token', function () {
    $user = User::factory()->create(['password' => 'password123']);

    $first = $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
    ])->assertOk()->json('token');

    $second = $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
    ])->assertOk()->json('token');

    $this->withToken($first)->postJson('/api/auth/logout')->assertOk();

    $this->withToken($first)->getJson('/api/auth/me')->assertUnauthorized();
    $this->withToken($second)->getJson('/api/auth/me')->assertOk();
});
