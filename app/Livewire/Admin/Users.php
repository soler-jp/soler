<?php

namespace App\Livewire\Admin;

use App\Models\PasswordlessLoginLink;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Users extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $submitError = '';

    public ?string $generatedLoginLink = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->is_admin, 403);
    }

    public function createUser(): void
    {

        $this->validate([
            'name' => ['required', 'string'],
            'email' => [
                'required',
                'email',
                Rule::unique('users', 'email'),
            ],
            'password' => ['required', 'string', 'min:8'],
        ]);

        User::create([
            'name' => $this->name,
            'email' => $this->email,
            'password' => Hash::make($this->password),
            'is_admin' => false,
        ]);
    }

    public function generateLoginLink(int $userId): void
    {
        abort_unless(auth()->user()?->is_admin, 403);
        $user = User::findOrFail($userId);
        PasswordlessLoginLink::where('user_id', $user->id)->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $token = Str::random(64);
        PasswordlessLoginLink::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7)]);
        $this->generatedLoginLink = route('passwordless.login', ['token' => $token]);
    }

    public function revokeLoginLinks(int $userId): void
    {
        abort_unless(auth()->user()?->is_admin, 403);
        PasswordlessLoginLink::where('user_id', $userId)->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $this->generatedLoginLink = null;
    }

    public function render()
    {
        return view('livewire.admin.users', [
            'users' => User::orderBy('id')->get(),
        ]);
    }
}
