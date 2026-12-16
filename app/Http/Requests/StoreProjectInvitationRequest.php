<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Invite by user_id or shareable invite_code (exactly one). The invitee must accept.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'invite_code' => ['nullable', 'string', 'size:8'],
            'role' => ['required', 'string', 'exists:roles,name'],
        ];
    }
}
