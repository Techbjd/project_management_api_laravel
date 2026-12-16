<?php

use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectMember;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

function projectOwnedBy(User $owner): Project
{
    $project = Project::factory()->create(['created_by' => $owner->id]);

    ProjectMember::create([
        'project_id' => $project->id,
        'user_id' => $owner->id,
        'role_id' => Role::where('name', 'owner')->firstOrFail()->id,
    ]);

    return $project;
}

test('invitee sees, accepts and becomes a member with the invited role', function (): void {
    $owner = User::factory()->create();
    $invitee = User::factory()->create();
    $project = projectOwnedBy($owner);

    $this->withToken($owner->createToken('test'))
        ->postJson("/api/projects/{$project->id}/invitations", ['user_id' => $invitee->id, 'role' => 'manager'])
        ->assertCreated();

    $inviteeToken = $invitee->createToken('test');
    $invitation = $this->withToken($inviteeToken)->getJson('/api/invitations')
        ->assertOk()
        ->assertJsonPath('invitations.0.project.name', $project->name)
        ->assertJsonPath('invitations.0.role', 'manager')
        ->json('invitations.0');

    $this->withToken($inviteeToken)->getJson("/api/projects/{$project->id}")->assertForbidden();

    $this->withToken($inviteeToken)->postJson("/api/invitations/{$invitation['id']}/accept")
        ->assertOk()
        ->assertJsonPath('member.role', 'manager');

    $this->withToken($inviteeToken)->getJson("/api/projects/{$project->id}")->assertOk();
    expect(ProjectInvitation::find($invitation['id'])->status)->toBe(ProjectInvitation::STATUS_ACCEPTED);

    $this->withToken($inviteeToken)->postJson("/api/invitations/{$invitation['id']}/accept")->assertStatus(400);
});

test('declining keeps the user out of the project', function (): void {
    $owner = User::factory()->create();
    $invitee = User::factory()->create();
    $project = projectOwnedBy($owner);

    $this->withToken($owner->createToken('test'))
        ->postJson("/api/projects/{$project->id}/invitations", ['user_id' => $invitee->id, 'role' => 'viewer'])
        ->assertCreated();

    $inviteeToken = $invitee->createToken('test');
    $invitationId = $this->withToken($inviteeToken)->getJson('/api/invitations')->json('invitations.0.id');

    $this->withToken($inviteeToken)->postJson("/api/invitations/{$invitationId}/decline")->assertOk();
    $this->withToken($inviteeToken)->getJson('/api/invitations')->assertJsonCount(0, 'invitations');
    $this->withToken($inviteeToken)->getJson("/api/projects/{$project->id}")->assertForbidden();
});

test('only the invitee can accept or decline an invitation', function (): void {
    $owner = User::factory()->create();
    $invitee = User::factory()->create();
    $stranger = User::factory()->create();
    $project = projectOwnedBy($owner);

    $this->withToken($owner->createToken('test'))
        ->postJson("/api/projects/{$project->id}/invitations", ['user_id' => $invitee->id, 'role' => 'member'])
        ->assertCreated();

    $invitationId = ProjectInvitation::value('id');
    $strangerToken = $stranger->createToken('test');

    $this->withToken($strangerToken)->postJson("/api/invitations/{$invitationId}/accept")->assertNotFound();
    $this->withToken($strangerToken)->postJson("/api/invitations/{$invitationId}/decline")->assertNotFound();
    expect(ProjectInvitation::find($invitationId)->status)->toBe(ProjectInvitation::STATUS_PENDING);
});

test('duplicate pending invitations, existing members and owner role are rejected', function (): void {
    $owner = User::factory()->create();
    $invitee = User::factory()->create();
    $project = projectOwnedBy($owner);
    $token = $owner->createToken('test');

    $this->withToken($token)->postJson("/api/projects/{$project->id}/invitations", ['user_id' => $invitee->id, 'role' => 'member'])
        ->assertCreated();

    $this->withToken($token)->postJson("/api/projects/{$project->id}/invitations", ['user_id' => $invitee->id, 'role' => 'member'])
        ->assertStatus(400);

    $this->withToken($token)->postJson("/api/projects/{$project->id}/invitations", ['user_id' => $owner->id, 'role' => 'member'])
        ->assertStatus(400);

    $this->withToken($token)->postJson("/api/projects/{$project->id}/invitations", ['user_id' => $invitee->id, 'role' => 'owner'])
        ->assertStatus(400);
});

test('owner can list and cancel pending invitations, members cannot', function (): void {
    $owner = User::factory()->create();
    $invitee = User::factory()->create();
    $project = projectOwnedBy($owner);
    $ownerToken = $owner->createToken('test');

    $this->withToken($ownerToken)->postJson("/api/projects/{$project->id}/invitations", ['user_id' => $invitee->id, 'role' => 'member'])
        ->assertCreated();

    $invitation = ProjectInvitation::first();

    $this->withToken($ownerToken)->getJson("/api/projects/{$project->id}/invitations")
        ->assertOk()
        ->assertJsonCount(1, 'invitations');

    $this->withToken($invitee->createToken('test'))->getJson("/api/projects/{$project->id}/invitations")->assertForbidden();

    $this->withToken($ownerToken)->deleteJson("/api/projects/{$project->id}/invitations/{$invitation->id}")->assertOk();
    $this->withToken($ownerToken)->getJson("/api/projects/{$project->id}/invitations")->assertJsonCount(0, 'invitations');
});

test('demo seeder creates five accounts that can log in', function (): void {
    $this->seed(DemoUserSeeder::class);

    foreach (range(1, 5) as $number) {
        $this->postJson('/api/auth/login', [
            'email' => "demo{$number}@example.com",
            'password' => 'password123',
        ])->assertOk();
    }

    expect(User::where('invite_code', 'DEMOUSR3')->exists())->toBeTrue();
});
