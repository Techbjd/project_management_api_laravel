<?php

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProjectPermission
{
    /**
     * Require a project-scoped permission for the {project} route parameter.
     *
     * Must run after auth.token so $request->user() is set.
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $project = $request->route('project');

        if (! $project instanceof Project) {
            return response()->json(['message' => 'Project not found.'], 404);
        }

        $user = $request->user();

        if ($user === null || ! $user->hasProjectPermission($project, $permission)) {
            return response()->json(['message' => 'This action is forbidden.'], 403);
        }

        return $next($request);
    }
}
