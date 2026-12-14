<?php

use App\Models\User;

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
    ])->assertStatus(422);
});
