<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexTaskRequest;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TaskController extends Controller
{
    public function index(IndexTaskRequest $request, Project $project): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $search = $filters['q'] ?? null;

        $tasks = $project->tasks()
            ->with('assignee')
            ->when($search !== null, fn ($query) => $query->where(function ($query) use ($search): void {
                $term = '%'.strtolower(addcslashes($search, '%_\\')).'%';

                $query->whereRaw('LOWER(title) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(subtitle) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$term]);
            }))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['priority'] ?? null, fn ($query, $priority) => $query->where('priority', $priority))
            ->when($filters['assignee_id'] ?? null, fn ($query, $assignee) => $query->where('assignee_id', $assignee))
            ->latest()
            ->paginate(15);

        return TaskResource::collection($tasks);
    }

    public function store(StoreTaskRequest $request, Project $project): JsonResponse
    {
        $user = $request->user();
        $assigneeId = $request->input('assignee_id');

        if ($assigneeId !== null) {
            if (! $project->members()->where('user_id', $assigneeId)->exists()) {
                return response()->json(['message' => 'Assignee must be a project member.'], 400);
            }

            if ((int) $assigneeId !== $user->id && ! $user->hasProjectPermission($project, 'tasks.assign')) {
                return response()->json(['message' => 'This action is forbidden.'], 403);
            }
        }

        $task = $project->tasks()->create([
            ...$request->safe()->only(['title', 'subtitle', 'description', 'status', 'priority', 'estimated_hours', 'labels', 'due_date', 'assignee_id']),
            'created_by' => $user->id,
        ]);

        return response()->json(['task' => new TaskResource($task->load('assignee'))], 201);
    }

    public function show(Project $project, Task $task): JsonResponse
    {
        abort_unless($task->project_id === $project->id, 404);

        return response()->json(['task' => new TaskResource($task->load('assignee'))]);
    }

    public function update(UpdateTaskRequest $request, Project $project, Task $task): JsonResponse
    {
        abort_unless($task->project_id === $project->id, 404);

        $user = $request->user();
        $isSelfService = $task->assignee_id === $user->id || $task->created_by === $user->id;

        if (! $user->hasProjectPermission($project, 'tasks.update') && ! $isSelfService) {
            return response()->json(['message' => 'This action is forbidden.'], 403);
        }

        if ($request->has('assignee_id') && ! $user->hasProjectPermission($project, 'tasks.assign')) {
            return response()->json(['message' => 'This action is forbidden.'], 403);
        }

        $assigneeId = $request->input('assignee_id');

        if ($assigneeId !== null && ! $project->members()->where('user_id', $assigneeId)->exists()) {
            return response()->json(['message' => 'Assignee must be a project member.'], 400);
        }

        $task->update($request->safe()->only(['title', 'subtitle', 'description', 'status', 'priority', 'estimated_hours', 'labels', 'due_date', 'assignee_id']));

        return response()->json(['task' => new TaskResource($task->load('assignee'))]);
    }

    public function destroy(Project $project, Task $task): JsonResponse
    {
        abort_unless($task->project_id === $project->id, 404);

        $task->delete();

        return response()->json(['message' => 'Task deleted.']);
    }
}
