<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectInvitationRequest;
use App\Http\Resources\ProjectInvitationResource;
use App\Http\Resources\ProjectMemberResource;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProjectInvitationController extends Controller
{
    /**
     * Pending invitations for a project (what the team is waiting on).
     */
    public function index(Project $project): JsonResponse
    {
        $invitations = $project->invitations()
            ->pending()
            ->with(['project', 'invitee', 'inviter', 'role'])
            ->latest()
            ->get();

        return response()->json(['invitations' => ProjectInvitationResource::collection($invitations)]);
    }

    /**
     * Invite a user by user_id or invite_code. Nothing is added until the invitee accepts.
     */
    public function store(StoreProjectInvitationRequest $request, Project $project): JsonResponse
    {
        $userId = $request->integer('user_id');
        $code = $request->input('invite_code');

        if (($userId && $code) || (! $userId && ! $code)) {
            return response()->json(['message' => 'Provide either user_id or invite_code.'], 400);
        }

        if ($code) {
            $target = User::where('invite_code', strtoupper((string) $code))->first();

            if ($target === null) {
                return response()->json(['message' => 'Invite code not found.'], 404);
            }

            $userId = $target->id;
        }

        $role = Role::where('name', $request->string('role'))->firstOrFail();

        if ($role->name === 'owner') {
            return response()->json(['message' => 'The owner role cannot be granted by invitation.'], 400);
        }

        if ($project->members()->where('user_id', $userId)->exists()) {
            return response()->json(['message' => 'User is already a project member.'], 400);
        }

        if ($project->invitations()->pending()->where('invited_user_id', $userId)->exists()) {
            return response()->json(['message' => 'An invitation is already pending for this user.'], 400);
        }

        $invitation = $project->invitations()->create([
            'invited_user_id' => $userId,
            'invited_by' => $request->user()->id,
            'role_id' => $role->id,
            'status' => ProjectInvitation::STATUS_PENDING,
        ]);

        return response()->json([
            'invitation' => new ProjectInvitationResource($invitation->load(['project', 'invitee', 'inviter', 'role'])),
        ], 201);
    }

    /**
     * Cancel a pending invitation.
     */
    public function destroy(Project $project, ProjectInvitation $invitation): JsonResponse
    {
        if ($invitation->status !== ProjectInvitation::STATUS_PENDING) {
            return response()->json(['message' => 'Only pending invitations can be cancelled.'], 400);
        }

        $invitation->delete();

        return response()->json(['message' => 'Invitation cancelled.']);
    }

    /**
     * Invitations addressed to the logged-in user.
     */
    public function mine(Request $request): JsonResponse
    {
        $invitations = ProjectInvitation::query()
            ->where('invited_user_id', $request->user()->id)
            ->pending()
            ->with(['project', 'invitee', 'inviter', 'role'])
            ->latest()
            ->get();

        return response()->json(['invitations' => ProjectInvitationResource::collection($invitations)]);
    }

    /**
     * Accept an invitation and become a project member with the invited role.
     */
    public function accept(Request $request, ProjectInvitation $invitation): JsonResponse
    {
        $this->ensureInvitee($request, $invitation);

        if ($invitation->status !== ProjectInvitation::STATUS_PENDING) {
            return response()->json(['message' => 'This invitation is no longer pending.'], 400);
        }

        try {
            $member = DB::transaction(function () use ($invitation) {
                $member = $invitation->project->members()->create([
                    'user_id' => $invitation->invited_user_id,
                    'role_id' => $invitation->role_id,
                ]);

                $invitation->update(['status' => ProjectInvitation::STATUS_ACCEPTED]);

                return $member;
            });
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }

        return response()->json(['member' => new ProjectMemberResource($member->load(['user', 'role']))]);
    }

    /**
     * Decline an invitation addressed to the logged-in user.
     */
    public function decline(Request $request, ProjectInvitation $invitation): JsonResponse
    {
        $this->ensureInvitee($request, $invitation);

        if ($invitation->status !== ProjectInvitation::STATUS_PENDING) {
            return response()->json(['message' => 'This invitation is no longer pending.'], 400);
        }

        $invitation->update(['status' => ProjectInvitation::STATUS_DECLINED]);

        return response()->json(['message' => 'Invitation declined.']);
    }

    private function ensureInvitee(Request $request, ProjectInvitation $invitation): void
    {
        abort_unless($invitation->invited_user_id === $request->user()->id, 404);
    }
}
