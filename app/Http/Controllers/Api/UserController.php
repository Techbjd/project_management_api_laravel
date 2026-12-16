<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /**
     * Search users by name so they can be added to a project. Emails are not exposed.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $term = '%'.strtolower(addcslashes((string) $validated['q'], '%_\\')).'%';

        $users = User::query()
            ->whereRaw('LOWER(name) LIKE ?', [$term])
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name']);

        return response()->json(['users' => $users]);
    }
}
