<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Replace the project_members.role enum with a role_id foreign key.
     * Base roles are inserted here so the backfill works even when the
     * RolePermissionSeeder has never run.
     */
    public function up(): void
    {
        $now = now();

        foreach (
            [
                'owner' => 'Full control over the project, its members and all tasks.',
                'manager' => 'Manages tasks and members. Cannot delete the project or manage owners.',
                'member' => 'Works on tasks. Can create tasks and update tasks assigned to them.',
                'viewer' => 'Read-only access to the project and its tasks.',
            ] as $name => $description
        ) {
            DB::table('roles')->updateOrInsert(
                ['name' => $name],
                ['description' => $description, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        Schema::table('project_members', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->constrained('roles')->restrictOnDelete();
        });

        $ids = DB::table('roles')->pluck('id', 'name');

        foreach (['owner', 'manager', 'member'] as $role) {
            DB::table('project_members')
                ->where('role', $role)
                ->update(['role_id' => $ids[$role]]);
        }

        // The old partial unique index references the dropped column.
        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS project_members_single_owner');
        }

        Schema::table('project_members', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('project_members', function (Blueprint $table) {
            $table->enum('role', ['owner', 'manager', 'member'])->default('member');
        });

        $ids = DB::table('roles')->pluck('name', 'id');

        foreach (DB::table('project_members')->select(['id', 'role_id'])->get() as $member) {
            DB::table('project_members')
                ->where('id', $member->id)
                ->update(['role' => $ids[$member->role_id] ?? 'member']);
        }

        Schema::table('project_members', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
        });

        if (in_array(Schema::getConnection()->getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX project_members_single_owner ON project_members (project_id) WHERE role = 'owner'");
        }
    }
};
