<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\PasswordlessLoginLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PasswordlessLoginController extends Controller
{
    public function consume(string $token): RedirectResponse
    {
        $link = DB::transaction(function () use ($token): ?PasswordlessLoginLink {
            $link = PasswordlessLoginLink::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();

            if ($link === null || ! $link->isUsable()) {
                return null;
            }

            $link->update(['used_at' => now()]);

            return $link->load('user');
        });

        if ($link === null) {
            return redirect()->route('login')->with('status', __('admin_users.invalid'));
        }

        Auth::login($link->user);
        request()->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
