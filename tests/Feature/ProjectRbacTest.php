<?php

use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

function makeProjectWithRoles(): array
{
    $owner = User::factory()->create();
    $manager = User::factory()->create();
    $member = User::factory()->create();
    $viewer = User::factory()->create();

    $project = Project::factory()->create(['created_by' => $owner->id]);

    $roleId = fn (string $name) => Role::where('name', $name)->firstOrFail()->id;

    foreach ([$owner->id => 'owner', $manager->id => 'manager', $member->id => 'member', $viewer->id => 'viewer'] as $userId => $role) {
        ProjectMember::create(['project_id' => $project->id, 'user_id' => $userId, 'role_id' => $roleId($role)]);
    }

    return compact('project', 'owner', 'manager', 'member', 'viewer');
}

function tokenFor(User $user): string
{
    return $user->createToken('test');
}

test('non member cannot view project', function (): void {
    ['project' => $project] = makeProjectWithRoles();
    $outsider = User::factory()->create();

    $this->withToken(tokenFor($outsider))
        ->getJson("/api/projects/{$project->id}")
        ->assertForbidden();
});

test('invite by code creates a pending invitation and unknown code gives 404', function (): void {
    $this->seed(RolePermissionSeeder::class);

    $owner = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->create(['created_by' => $owner->id]);
    ProjectMember::create([
        'project_id' => $project->id,
        'user_id' => $owner->id,
        'role_id' => Role::where('name', 'owner')->firstOrFail()->id,
    ]);

    $token = $owner->createToken('test');

    $this->withToken($token)->postJson("/api/projects/{$project->id}/invitations", [
        'invite_code' => $member->invite_code,
        'role' => 'member',
    ])->assertCreated()->assertJsonPath('invitation.status', 'pending');

    expect(
        ProjectMember::where('project_id', $project->id)->where('user_id', $member->id)->exists()
    )->toBeFalse();

    $this->withToken($token)->postJson("/api/projects/{$project->id}/invitations", [
        'invite_code' => 'NOPE1234',
        'role' => 'member',
    ])->assertNotFound();

    $this->withToken($token)->postJson("/api/projects/{$project->id}/invitations", [
        'user_id' => $member->id,
        'invite_code' => $member->invite_code,
        'role' => 'member',
    ])->assertStatus(400);

    $this->withToken($token)->postJson("/api/projects/{$project->id}/invitations", [
        'role' => 'member',
    ])->assertStatus(400);
});

test('guest is placed on the team but gets no access', function (): void {
    $this->seed(RolePermissionSeeder::class);

    $owner = User::factory()->create();
    $guestUser = User::factory()->create();
    $project = Project::factory()->create(['created_by' => $owner->id]);
    ProjectMember::create([
        'project_id' => $project->id,
        'user_id' => $owner->id,
        'role_id' => Role::where('name', 'owner')->firstOrFail()->id,
    ]);

    $ownerToken = $owner->createToken('test');

    $this->withToken($ownerToken)->postJson("/api/projects/{$project->id}/invitations", [
        'invite_code' => $guestUser->invite_code,
        'role' => 'guest',
    ])->assertCreated();

    $guestToken = $guestUser->createToken('test');
    $invitationId = $this->withToken($guestToken)->getJson('/api/invitations')->json('invitations.0.id');
    $this->withToken($guestToken)->postJson("/api/invitations/{$invitationId}/accept")->assertOk();

    // Hidden from their project list.
    $this->withToken($guestToken)->getJson('/api/projects')
        ->assertOk()
        ->assertJsonMissing(['id' => $project->id]);

    // Blocked everywhere else.
    $this->withToken($guestToken)->getJson("/api/projects/{$project->id}")->assertForbidden();
    $this->withToken($guestToken)->getJson("/api/projects/{$project->id}/tasks")->assertForbidden();
    $this->withToken($guestToken)->postJson("/api/projects/{$project->id}/tasks", [
        'title' => 'Guest task',
    ])->assertForbidden();

    // But the owner still sees them placed on the team.
    $this->withToken($ownerToken)->getJson("/api/projects/{$project->id}/members")
        ->assertOk()
        ->assertJsonFragment(['role' => 'guest']);
});

test('tasks get sequential ticket numbers with full ticket fields', function (): void {
    ['project' => $project, 'manager' => $manager] = makeProjectWithRoles();
    $token = tokenFor($manager);

    $payload = [
        'title' => 'Checkout flow',
        'subtitle' => 'Guest checkout variant',
        'description' => 'Build the full checkout flow.',
        'priority' => 'high',
        'estimated_hours' => 12.5,
        'labels' => ['frontend', 'urgent'],
        'due_date' => now()->addWeek()->toDateString(),
    ];

    $first = $this->withToken($token)->postJson("/api/projects/{$project->id}/tasks", $payload)
        ->assertCreated()
        ->assertJsonPath('task.ticket_number', 1)
        ->assertJsonPath('task.subtitle', 'Guest checkout variant')
        ->assertJsonPath('task.labels', ['frontend', 'urgent'])
        ->json('task');

    $this->withToken($token)->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Second ticket'])
        ->assertCreated()
        ->assertJsonPath('task.ticket_number', 2);

    // Ticket numbers restart per project.
    $other = Project::factory()->create(['created_by' => $manager->id]);
    ProjectMember::create([
        'project_id' => $other->id,
        'user_id' => $manager->id,
        'role_id' => Role::where('name', 'manager')->firstOrFail()->id,
    ]);

    $this->withToken($token)->postJson("/api/projects/{$other->id}/tasks", ['title' => 'Other project ticket'])
        ->assertCreated()
        ->assertJsonPath('task.ticket_number', 1);

    expect($first['ticket_number'])->toBe(1);
});

test('task ticket fields can be updated and validated', function (): void {
    ['project' => $project, 'manager' => $manager] = makeProjectWithRoles();
    $token = tokenFor($manager);

    $id = $this->withToken($token)->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Patch me'])
        ->assertCreated()->json('task.id');

    $this->withToken($token)->patchJson("/api/projects/{$project->id}/tasks/{$id}", [
        'subtitle' => 'New sub',
        'estimated_hours' => 3.25,
        'labels' => ['backend'],
    ])->assertOk()->assertJsonPath('task.subtitle', 'New sub');

    $this->withToken($token)->patchJson("/api/projects/{$project->id}/tasks/{$id}", [
        'estimated_hours' => -1,
    ])->assertStatus(400);

    $this->withToken($token)->patchJson("/api/projects/{$project->id}/tasks/{$id}", [
        'labels' => array_fill(0, 11, 'x'),
    ])->assertStatus(400);
});

test('project list shows member projects but hides guest placements', function (): void {
    $this->seed(RolePermissionSeeder::class);

    $owner = User::factory()->create();
    $member = User::factory()->create();
    $guestUser = User::factory()->create();
    $project = Project::factory()->create(['created_by' => $owner->id]);

    $roleId = fn (string $name) => Role::where('name', $name)->firstOrFail()->id;

    foreach ([$owner->id => 'owner', $member->id => 'member', $guestUser->id => 'guest'] as $userId => $role) {
        ProjectMember::create(['project_id' => $project->id, 'user_id' => $userId, 'role_id' => $roleId($role)]);
    }

    // Regression: the list must actually contain projects for real members.
    $this->withToken($member->createToken('test'))->getJson('/api/projects')
        ->assertOk()
        ->assertJsonFragment(['id' => $project->id, 'my_role' => 'member']);

    $this->withToken($guestUser->createToken('test'))->getJson('/api/projects')
        ->assertOk()
        ->assertJsonMissing(['id' => $project->id]);
});

test('only the creator can update their project', function (): void {
    ['project' => $project, 'owner' => $owner, 'manager' => $manager] = makeProjectWithRoles();

    $this->withToken(tokenFor($manager))
        ->patchJson("/api/projects/{$project->id}", ['name' => 'Manager rename'])
        ->assertForbidden();

    $this->withToken(tokenFor($owner))
        ->patchJson("/api/projects/{$project->id}", ['name' => 'Owner rename'])
        ->assertOk()
        ->assertJsonPath('project.name', 'Owner rename');
});

test('owner can delete project but member cannot', function (): void {
    ['project' => $project, 'owner' => $owner, 'member' => $member] = makeProjectWithRoles();

    $this->withToken(tokenFor($member))
        ->deleteJson("/api/projects/{$project->id}")
        ->assertForbidden();

    $this->withToken(tokenFor($owner))
        ->deleteJson("/api/projects/{$project->id}")
        ->assertOk();

    $this->assertDatabaseMissing('projects', ['id' => $project->id]);
});

test('manager can create task but viewer cannot', function (): void {
    ['project' => $project, 'manager' => $manager, 'viewer' => $viewer] = makeProjectWithRoles();

    $this->withToken(tokenFor($manager))
        ->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Managed task'])
        ->assertCreated();

    $this->withToken(tokenFor($viewer))
        ->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Viewer task'])
        ->assertForbidden();
});

test('member can update assigned task but not others tasks', function (): void {
    ['project' => $project, 'manager' => $manager, 'member' => $member] = makeProjectWithRoles();

    $assigned = Task::factory()->create([
        'project_id' => $project->id,
        'created_by' => $manager->id,
        'assignee_id' => $member->id,
    ]);
    $other = Task::factory()->create([
        'project_id' => $project->id,
        'created_by' => $manager->id,
    ]);

    $this->withToken(tokenFor($member))
        ->patchJson("/api/projects/{$project->id}/tasks/{$assigned->id}", ['status' => 'in_progress'])
        ->assertOk();

    $this->withToken(tokenFor($member))
        ->patchJson("/api/projects/{$project->id}/tasks/{$other->id}", ['status' => 'in_progress'])
        ->assertForbidden();
});

test('member cannot delete task but manager can', function (): void {
    ['project' => $project, 'manager' => $manager, 'member' => $member] = makeProjectWithRoles();

    $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id]);

    $this->withToken(tokenFor($member))
        ->deleteJson("/api/projects/{$project->id}/tasks/{$task->id}")
        ->assertForbidden();

    $this->withToken(tokenFor($manager))
        ->deleteJson("/api/projects/{$project->id}/tasks/{$task->id}")
        ->assertOk();
});

test('only owner can change member roles', function (): void {
    ['project' => $project, 'owner' => $owner, 'manager' => $manager, 'member' => $member] = makeProjectWithRoles();

    $membership = ProjectMember::where('project_id', $project->id)->where('user_id', $member->id)->firstOrFail();

    $this->withToken(tokenFor($manager))
        ->patchJson("/api/projects/{$project->id}/members/{$membership->id}", ['role' => 'manager'])
        ->assertForbidden();

    $this->withToken(tokenFor($owner))
        ->patchJson("/api/projects/{$project->id}/members/{$membership->id}", ['role' => 'manager'])
        ->assertOk();

    expect($membership->fresh()->role->name)->toBe('manager');
});

test('owner membership cannot be removed or demoted', function (): void {
    ['project' => $project, 'owner' => $owner] = makeProjectWithRoles();

    $ownership = ProjectMember::where('project_id', $project->id)->where('user_id', $owner->id)->firstOrFail();

    $this->withToken(tokenFor($owner))
        ->deleteJson("/api/projects/{$project->id}/members/{$ownership->id}")
        ->assertStatus(400);

    $this->withToken(tokenFor($owner))
        ->patchJson("/api/projects/{$project->id}/members/{$ownership->id}", ['role' => 'member'])
        ->assertStatus(400);
});

test('task list filters by search text, status, priority and assignee', function (): void {
    ['project' => $project, 'owner' => $owner, 'member' => $member] = makeProjectWithRoles();
    $token = tokenFor($owner);

    $login = $this->withToken($token)->postJson("/api/projects/{$project->id}/tasks", [
        'title' => 'Fix login bug', 'description' => 'Users cannot log in', 'priority' => 'high', 'status' => 'in_progress', 'assignee_id' => $member->id,
    ])->assertCreated();

    $this->withToken($token)->postJson("/api/projects/{$project->id}/tasks", [
        'title' => 'Write docs', 'subtitle' => 'API reference', 'priority' => 'low',
    ])->assertCreated();

    $this->withToken($token)->getJson("/api/projects/{$project->id}/tasks?q=LOGIN")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Fix login bug');

    $this->withToken($token)->getJson("/api/projects/{$project->id}/tasks?q=api")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Write docs');

    $this->withToken($token)->getJson("/api/projects/{$project->id}/tasks?status=in_progress&priority=high")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->withToken($token)->getJson("/api/projects/{$project->id}/tasks?assignee_id={$member->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->withToken($token)->getJson("/api/projects/{$project->id}/tasks?q=a")->assertStatus(400);
    $this->withToken($token)->getJson("/api/projects/{$project->id}/tasks?status=bogus")->assertStatus(400);
});
