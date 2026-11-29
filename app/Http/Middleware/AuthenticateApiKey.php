<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * 外部連携 API の認証：API キーからユーザを特定する。
 *
 * キーは `Authorization: Bearer <key>`、無ければ `X-API-Key: <key>` から読む。
 * セッションのログイン状態は見ない（API キーが唯一の認証手段）。
 */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->bearerToken() ?: $request->header('X-API-Key');

        $user = is_string($key) && $key !== ''
            ? User::where('api_key', $key)->first()
            : null;

        if (! $user || ! $user->is_active) {
            return response()->json(['message' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        Auth::setUser($user);

        return $next($request);
    }
}
