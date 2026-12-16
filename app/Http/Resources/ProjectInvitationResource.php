<?php

namespace App\Http\Resources;

use App\Models\ProjectInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProjectInvitation */
class ProjectInvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'role' => $this->role->name,
            'project' => [
                'id' => $this->project->id,
                'name' => $this->project->name,
            ],
            'invitee' => [
                'id' => $this->invitee->id,
                'name' => $this->invitee->name,
            ],
            'invited_by' => [
                'id' => $this->inviter->id,
                'name' => $this->inviter->name,
            ],
            'created_at' => $this->created_at,
        ];
    }
}
