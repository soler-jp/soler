<?php

namespace App\Http\Controllers;

use App\Exceptions\SandboxIssueException;
use App\Models\SandboxSession;
use App\Sandbox\SandboxSeederRegistry;
use App\Services\SandboxSessionIssuer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SandboxController extends Controller
{
    public function __construct(
        private SandboxSeederRegistry $registry,
        private SandboxSessionIssuer $issuer,
    ) {}

    public function index(Request $request): View
    {
        $availability = $this->issuer->availabilityFor($request->ip() ?? 'unknown');

        return view('sandbox.index', [
            'seedOptions' => $this->registry->options(),
            'sandboxCanIssue' => $availability['can_issue'],
            'sandboxIssueBlockedReason' => $availability['reason'],
        ]);
    }

    public function issue(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'seed_type' => ['required', 'string'],
        ]);

        try {
            $sandboxSession = $this->issuer->issue($validated['seed_type'], $request->ip() ?? 'unknown');
        } catch (SandboxIssueException $exception) {
            return back()->withErrors([
                'sandbox' => $exception->getMessage(),
            ])->withInput();
        }

        return redirect()->route('sandbox.enter', ['token' => $sandboxSession->token]);
    }

    public function enter(Request $request, string $token): RedirectResponse
    {
        $sandboxSession = SandboxSession::query()
            ->with('user')
            ->where('token', $token)
            ->first();

        if (! $sandboxSession instanceof SandboxSession || $sandboxSession->isExpired()) {
            return redirect()->route('sandbox.expired');
        }

        // 同じ sandbox ユーザーとして既にログイン済みなら、logout → login の churn を避けて素通りする。
        // これによって別タブで開いている CSRF トークンが無効化されるのを防ぐ。
        $alreadyAuthenticated = Auth::guard('web')->check()
            && Auth::guard('web')->id() === $sandboxSession->user_id
            && $request->session()->get(SandboxSession::SESSION_TOKEN_KEY) === $sandboxSession->token;

        if (! $alreadyAuthenticated) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            Auth::guard('web')->login($sandboxSession->user);
            // Laravel の login() は内部で session→regenerate(true) を呼ぶが、
            // 標準の Breeze/Fortify のログイン導線と同じくセッション固定化への
            // 二重防御として明示的にも regenerate() しておく。
            $request->session()->regenerate();
            $request->session()->put(SandboxSession::SESSION_TOKEN_KEY, $sandboxSession->token);
        }

        return redirect()->to($this->destinationFor($sandboxSession));
    }

    private function destinationFor(SandboxSession $sandboxSession): string
    {
        return $sandboxSession->user->selectedBusinessUnit?->currentFiscalYear !== null
            ? route('dashboard')
            : route('initialize');
    }

    public function expired(): View
    {
        return view('sandbox.expired');
    }
}
