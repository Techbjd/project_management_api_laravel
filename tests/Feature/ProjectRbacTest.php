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
