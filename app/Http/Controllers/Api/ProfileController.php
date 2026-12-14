<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProfileRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    /**
     * View the authenticated user's profile. Self-scoped, so no
     * project permission check is needed — auth.token is enough.
     */
    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->profile;

        if ($profile === null) {
            return response()->json(['message' => 'Profile not set up yet.'], 404);
        }

        return response()->json(['profile' => new ProfileResource($profile)]);
    }

    /**
     * Create the authenticated user's profile. One profile per user.
     */
    public function store(StoreProfileRequest $request): JsonResponse
    {
        if ($request->user()->profile()->exists()) {
            return response()->json(['message' => 'Profile already exists.'], 400);
        }

        $profile = $request->user()->profile()->create([
            ...$request->safe()->except('avatar'),
            'avatar_path' => $this->storeAvatar($request),
        ]);

        return response()->json(['profile' => new ProfileResource($profile)], 201);
    }

    /**
     * Update the authenticated user's profile.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $profile = $request->user()->profile;

        if ($profile === null) {
            return response()->json(['message' => 'Profile not set up yet.'], 404);
        }

        $avatarPath = $this->storeAvatar($request);

        if ($avatarPath !== null) {
            $this->deleteAvatar($profile->avatar_path);
        }

        $profile->update([
            ...$request->safe()->except('avatar'),
            ...($avatarPath !== null ? ['avatar_path' => $avatarPath] : []),
        ]);

        return response()->json(['profile' => new ProfileResource($profile->fresh())]);
    }

    private function storeAvatar(StoreProfileRequest|UpdateProfileRequest $request): ?string
    {
        if (! $request->hasFile('avatar')) {
            return null;
        }

        return $request->file('avatar')->store('avatars', 'public');
    }

    private function deleteAvatar(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('public')->delete($path);
        }
    }
}
