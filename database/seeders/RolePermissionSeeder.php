<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * The permission matrix: permission name => description.
     *
     * @var array<string, string>
     */
    public const PERMISSIONS = [
        'projects.view' => 'View the project and its overview.',
        'projects.update' => 'Edit project name and description.',
        'projects.delete' => 'Delete the project and everything in it.',
        'members.view' => 'List project members and their roles.',
        'members.invite' => 'Add new members to the project.',
        'members.remove' => 'Remove members from the project.',
        'roles.assign' => 'Change a member role.',
        'tasks.view' => 'View project tasks.',
        'tasks.create' => 'Create new tasks in the project.',
        'tasks.update' => 'Edit any task. Members without this can still update tasks assigned to or created by them.',
        'tasks.assign' => 'Assign tasks to other members.',
        'tasks.delete' => 'Delete tasks.',
    ];

    /**
     * Role name => granted permission names. Idempotent via sync.
     *
     * @var array<string, array<int, string>>
     */
    public const MATRIX = [
        'owner' => [
            'projects.view', 'projects.update', 'projects.delete',
            'members.view', 'members.invite', 'members.remove',
            'roles.assign',
            'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.delete',
        ],
        'manager' => [
            'projects.view',
            'members.view', 'members.invite', 'members.remove',
            'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.delete',
        ],
        'member' => [
            'projects.view',
            'members.view',
            'tasks.view', 'tasks.create',
        ],
        'viewer' => [
            'projects.view',
            'members.view',
            'tasks.view',
        ],
        // Placed on the team but granted nothing. Sees nothing, can do nothing.
        'guest' => [],
    ];

    /**
     * Role name => description.
     *
     * @var array<string, string>
     */
    public const ROLES = [
        'owner' => 'Full control over the project, its members and all tasks.',
        'manager' => 'Manages tasks and members. Cannot delete the project or change roles.',
        'member' => 'Works on tasks. Can create tasks and update tasks assigned to them.',
        'viewer' => 'Read-only access to the project and its tasks.',
        'guest' => 'Placed on the team but has no access yet.',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (self::PERMISSIONS as $name => $description) {
            Permission::firstOrCreate(['name' => $name], ['description' => $description]);
        }

        foreach (self::MATRIX as $roleName => $permissionNames) {
            $role = Role::firstOrCreate(
                ['name' => $roleName],
                ['description' => self::ROLES[$roleName]]
            );

            $ids = Permission::whereIn('name', $permissionNames)->pluck('id');
            $role->permissions()->sync($ids);
        }
    }
}
