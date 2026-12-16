<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedInteger('ticket_number')->nullable()->after('id');
            $table->string('subtitle', 255)->nullable()->after('title');
            $table->decimal('estimated_hours', 8, 2)->nullable()->after('priority');
            $table->json('labels')->nullable()->after('estimated_hours');
        });

        // Backfill per-project sequential ticket numbers for existing rows.
        foreach (DB::table('tasks')->select('project_id')->distinct()->pluck('project_id') as $projectId) {
            $number = 0;

            foreach (DB::table('tasks')->where('project_id', $projectId)->orderBy('id')->pluck('id') as $taskId) {
                $number++;
                DB::table('tasks')->where('id', $taskId)->update(['ticket_number' => $number]);
            }
        }

        Schema::table('tasks', function (Blueprint $table) {
            $table->unique(['project_id', 'ticket_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropUnique(['project_id', 'ticket_number']);
            $table->dropColumn(['ticket_number', 'subtitle', 'estimated_hours', 'labels']);
        });
    }
};
