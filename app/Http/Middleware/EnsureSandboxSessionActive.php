<?php

namespace App\Http\Middleware;

use App\Models\SandboxSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;

class EnsureSandboxSessionActive
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $token = $request->session()->get(SandboxSession::SESSION_TOKEN_KEY);

        if ($user === null || ! is_string($token) || $token === '') {
            return $next($request);
        }

        $sandboxSession = SandboxSession::query()
            ->where('token', $token)
            ->whereBelongsTo($user)
            ->first();

        if (! $sandboxSession instanceof SandboxSession || $sandboxSession->isExpired()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('sandbox.expired');
        }

        $request->attributes->set('sandboxSession', $sandboxSession);
        View::share('sandboxSession', $sandboxSession);

        return $next($request);
    }
}
