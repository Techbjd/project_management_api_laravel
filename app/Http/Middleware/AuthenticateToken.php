<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateToken
{
    /**
     * Authenticate the request via a Bearer personal access token.
     *
     * Accepts Sanctum-style "{id}|{plain}" tokens (hash compared with
     * hash_equals) as well as raw plain tokens.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();

        if ($bearer === null || $bearer === '') {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $record = $this->findToken($bearer);

        if ($record === null || $record->tokenable_type !== User::class) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($record->expires_at !== null && $record->expires_at->isPast()) {
            return response()->json(['message' => 'Token expired.'], 401);
        }

        $user = $record->tokenable;

        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $record->forceFill(['last_used_at' => now()])->save();
        $request->attributes->set('accessToken', $record);

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }

    private function findToken(string $bearer): ?PersonalAccessToken
    {
        if (str_contains($bearer, '|')) {
            [$id, $plain] = explode('|', $bearer, 2);

            if (! ctype_digit($id) || $plain === '') {
                return null;
            }

            /** @var PersonalAccessToken|null $record */
            $record = PersonalAccessToken::find($id);

            if ($record === null) {
                return null;
            }

            return hash_equals($record->token, hash('sha256', $plain)) ? $record : null;
        }

        return PersonalAccessToken::where('token', hash('sha256', $bearer))->first();
    }
}
