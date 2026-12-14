<?php

use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function profileToken(): array
{
    $user = User::factory()->create();

    return [$user, $user->createToken('test')];
}

test('profile routes require authentication', function (): void {
    $this->getJson('/api/profile')->assertUnauthorized();
    $this->postJson('/api/profile')->assertUnauthorized();
    $this->patchJson('/api/profile')->assertUnauthorized();
});

test('show returns 404 when profile not set up', function (): void {
    [$user, $token] = profileToken();

    $this->withToken($token)->getJson('/api/profile')->assertNotFound();
});

test('user can create and view profile', function (): void {
    [$user, $token] = profileToken();

    $response = $this->withToken($token)->postJson('/api/profile', [
        'phone' => '9800000001',
        'bio' => 'Backend developer.',
        'date_of_birth' => '1995-06-15',
    ])->assertCreated();

    $response->assertJsonPath('profile.phone', '9800000001');

    $this->withToken($token)->getJson('/api/profile')
        ->assertOk()
        ->assertJsonPath('profile.bio', 'Backend developer.');

    expect(Profile::where('user_id', $user->id)->exists())->toBeTrue();
});

test('profile cannot be created twice', function (): void {
    [$user, $token] = profileToken();
    Profile::factory()->create(['user_id' => $user->id]);

    $this->withToken($token)->postJson('/api/profile', [
        'phone' => '9800000002',
    ])->assertStatus(400);
});

test('user can update profile', function (): void {
    [$user, $token] = profileToken();
    Profile::factory()->create(['user_id' => $user->id, 'bio' => 'Old bio.']);

    $this->withToken($token)->patchJson('/api/profile', [
        'bio' => 'New bio.',
    ])->assertOk()->assertJsonPath('profile.bio', 'New bio.');
});

test('update returns 404 when profile not set up', function (): void {
    [, $token] = profileToken();

    $this->withToken($token)->patchJson('/api/profile', [
        'bio' => 'No profile yet.',
    ])->assertNotFound();
});

test('profile validation rejects bad input', function (): void {
    [$user, $token] = profileToken();
    Profile::factory()->create(['user_id' => $user->id]);

    $this->withToken($token)->patchJson('/api/profile', [
        'phone' => str_repeat('1', 21),
        'date_of_birth' => now()->addDay()->toDateString(),
    ])->assertStatus(400)->assertJsonValidationErrors(['phone', 'date_of_birth']);
});

test('avatar can be uploaded on create', function (): void {
    Storage::fake('public');
    [, $token] = profileToken();

    $response = $this->withToken($token)->post('/api/profile', [
        'bio' => 'With avatar.',
        'avatar' => UploadedFile::fake()->image('avatar.jpg'),
    ])->assertCreated();

    $url = $response->json('profile.avatar_url');

    expect($url)->not->toBeNull();

    $relativePath = ltrim(str_replace('/storage/', '', (string) parse_url((string) $url, PHP_URL_PATH)), '/');
    Storage::disk('public')->assertExists($relativePath);
});
