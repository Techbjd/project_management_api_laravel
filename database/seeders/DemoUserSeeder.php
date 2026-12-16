<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectMember;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoUserSeeder extends Seeder
{
    /**
     * Five demo accounts: demo1@example.com ... demo5@example.com, password "password123".
     * Invite codes are fixed (DEMOUSR1 ... DEMOUSR5) so they are easy to share in Postman.
     */
    public const PASSWORD = 'password123';

    /**
     * Demo project owned by demo1: demo2 is already a member, demo3-demo5 have pending invitations.
     *
     * @var array<int, string>
     */
    public const INVITED_ROLES = [
        3 => 'manager',
        4 => 'member',
        5 => 'viewer',
    ];

    public function run(): void
    {
        $users = collect(range(1, 5))->mapWithKeys(function (int $number): array {
            $user = User::updateOrCreate(
                ['email' => "demo{$number}@example.com"],
                [
                    'name' => "Demo User {$number}",
                    'password' => self::PASSWORD,
                    'invite_code' => "DEMOUSR{$number}",
                ],
            );

            return [$number => $user];
        });

        $project = Project::firstOrCreate(
            ['name' => 'Demo Project', 'created_by' => $users[1]->id],
            ['description' => 'Sample project to try invitations and tasks.'],
        );

        ProjectMember::firstOrCreate(
            ['project_id' => $project->id, 'user_id' => $users[1]->id],
            ['role_id' => Role::where('name', 'owner')->firstOrFail()->id],
        );

        ProjectMember::firstOrCreate(
            ['project_id' => $project->id, 'user_id' => $users[2]->id],
            ['role_id' => Role::where('name', 'member')->firstOrFail()->id],
        );

        foreach (self::INVITED_ROLES as $number => $roleName) {
            ProjectInvitation::firstOrCreate(
                ['project_id' => $project->id, 'invited_user_id' => $users[$number]->id, 'status' => ProjectInvitation::STATUS_PENDING],
                ['invited_by' => $users[1]->id, 'role_id' => Role::where('name', $roleName)->firstOrFail()->id],
            );
        }
    }
}
