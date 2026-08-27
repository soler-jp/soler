<?php

namespace App\Http\Middleware;

use App\Models\McpAccessToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMcpToken
{
    public const REQUEST_ATTRIBUTE_TOKEN = 'mcp_access_token';

    public function handle(Request $request, Closure $next): Response
    {
        $plainTextToken = $request->bearerToken();

        $token = $plainTextToken !== null
            ? McpAccessToken::findUsableByPlainTextToken($plainTextToken)
            : null;

        if ($token === null) {
            return response()->json(
                ['message' => 'Unauthenticated.'],
                401,
                ['WWW-Authenticate' => 'Bearer realm="mcp"'],
            );
        }

        // TODO: リクエストごとの書き込みを避けるため、last_used_at の更新頻度を間引く。
        $token->forceFill(['last_used_at' => now()])->save();

        Auth::setUser($token->user);
        $request->setUserResolver(fn (): ?\App\Models\User => $token->user);
        $request->attributes->set(self::REQUEST_ATTRIBUTE_TOKEN, $token);

        return $next($request);
    }
}
