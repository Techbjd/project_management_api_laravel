<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectMemberRequest;
use App\Http\Requests\UpdateProjectMemberRequest;
use App\Http\Resources\ProjectMemberResource;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

class ProjectMemberController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        $members = $project->members()->with(['user', 'role'])->get();

        return response()->json(['members' => ProjectMemberResource::collection($members)]);
    }

    public function store(StoreProjectMemberRequest $request, Project $project): JsonResponse
    {
        if ($project->members()->where('user_id', $request->integer('user_id'))->exists()) {
            return response()->json(['message' => 'User is already a project member.'], 400);
        }

        try {
            $member = $project->members()->create([
                'user_id' => $request->integer('user_id'),
                'role_id' => Role::where('name', $request->string('role'))->firstOrFail()->id,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }

        return response()->json(['member' => new ProjectMemberResource($member->load(['user', 'role']))], 201);
    }

    public function update(UpdateProjectMemberRequest $request, Project $project, ProjectMember $member): JsonResponse
    {
        $this->ensureSameProject($project, $member);

        if ($member->isOwnerRole()) {
            return response()->json(['message' => 'The owner role cannot be changed. Transfer ownership first.'], 400);
        }

        try {
            $member->update([
                'role_id' => Role::where('name', $request->string('role'))->firstOrFail()->id,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }

        return response()->json(['member' => new ProjectMemberResource($member->load(['user', 'role']))]);
    }

    public function destroy(Project $project, ProjectMember $member): JsonResponse
    {
        $this->ensureSameProject($project, $member);

        if ($member->isOwnerRole()) {
            return response()->json(['message' => 'The owner cannot be removed from the project.'], 400);
        }

        $member->delete();

        return response()->json(['message' => 'Member removed.']);
    }

    private function ensureSameProject(Project $project, ProjectMember $member): void
    {
        abort_unless($member->project_id === $project->id, 404);
    }
}
