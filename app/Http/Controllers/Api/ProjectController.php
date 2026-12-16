<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProjectController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        // Memberships whose role grants no permissions (e.g. guest)
        // are placed on the team but get no access, so hide them here.
        // Note: wherePivot must be called on the BelongsToMany relation
        // itself, not inside when(), which forwards to the base query
        // builder and misreads it as a dynamic where on a "pivot" column.
        $memberships = $request->user()->projects();

        if ($guestId = Role::where('name', 'guest')->value('id')) {
            $memberships->wherePivot('role_id', '!=', $guestId);
        }

        $projects = $memberships->withCount('members')->paginate(15);

        return ProjectResource::collection($projects);
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $project = Project::create([
            ...$request->safe()->only(['name', 'description']),
            'created_by' => $request->user()->id,
        ]);

        $project->members()->create([
            'user_id' => $request->user()->id,
            'role_id' => Role::where('name', 'owner')->firstOrFail()->id,
        ]);

        return response()->json(['project' => new ProjectResource($project)], 201);
    }

    public function show(Project $project): JsonResponse
    {
        return response()->json(['project' => new ProjectResource($project->loadCount('members'))]);
    }

    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        // Only the creator can change their own project.
        if ($project->created_by !== $request->user()->id) {
            return response()->json(['message' => 'This action is forbidden.'], 403);
        }

        $project->update($request->safe()->only(['name', 'description']));

        return response()->json(['project' => new ProjectResource($project)]);
    }

    public function destroy(Request $request, Project $project): JsonResponse
    {
        // Only the creator can delete their own project.
        if ($project->created_by !== $request->user()->id) {
            return response()->json(['message' => 'This action is forbidden.'], 403);
        }

        $project->delete();

        return response()->json(['message' => 'Project deleted.']);
    }
}
