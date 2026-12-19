<div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-2 text-sm sm:px-6 lg:px-8">

    <h1 class="text-xl font-bold">{{ __('admin_users.title') }}</h1>

    @if ($generatedLoginLink)
        <div class="rounded-card border border-status-info-border bg-status-info p-4 text-status-info-fg shadow-card">
            <p class="font-semibold">{{ __('admin_users.generated') }}</p>
            <input readonly value="{{ $generatedLoginLink }}" class="mt-2 w-full rounded-card border border-line bg-surface px-3 py-2 text-xs" />
            <p class="mt-1 text-xs">{{ __('admin_users.expires_in') }}</p>
        </div>
    @endif

    {{-- 登録フォーム --}}
    <div class="rounded-card border border-line bg-surface p-5 shadow-card">
        <h2 class="text-base font-semibold">新規ユーザー登録</h2>

        <div class="mt-4 grid gap-4 md:grid-cols-3 md:items-start">
            <label class="block">
                <span class="mb-1 block text-xs font-medium text-content-muted">名前</span>
                <input type="text" wire:model.defer="name" class="w-full rounded-card border border-line bg-canvas px-3 py-2 text-sm">
                @error('name')
                    <span class="text-red-500 text-sm">{{ $message }}</span>
                @enderror
            </label>

            <label class="block">
                <span class="mb-1 block text-xs font-medium text-content-muted">メールアドレス</span>
                <input type="email" wire:model.defer="email" class="w-full rounded-card border border-line bg-canvas px-3 py-2 text-sm">
                @error('email')
                    <span class="text-red-500 text-sm">{{ $message }}</span>
                @enderror
            </label>

            <label class="block">
                <span class="mb-1 block text-xs font-medium text-content-muted">パスワード</span>
                <input type="password" wire:model.defer="password" class="w-full rounded-card border border-line bg-canvas px-3 py-2 text-sm">
                @error('password')
                    <span class="text-red-500 text-sm">{{ $message }}</span>
                @enderror
            </label>

            <button wire:click="createUser" class="self-end rounded-card bg-action-primary px-4 py-2 text-sm text-action-primary-fg">
                登録
            </button>
        </div>
    </div>

    {{-- 一覧表示 --}}
    <div class="overflow-hidden rounded-card border border-line bg-surface shadow-card">
        <div class="border-b border-line px-5 py-4">
            <h2 class="text-base font-semibold">ユーザー一覧</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] table-auto text-sm">
                <thead class="bg-canvas text-xs text-content-muted">
                    <tr>
                        <th class="border-b border-line px-4 py-3 text-left">ID</th>
                        <th class="border-b border-line px-4 py-3 text-left">名前</th>
                        <th class="border-b border-line px-4 py-3 text-left">メール</th>
                        <th class="border-b border-line px-4 py-3 text-left">管理者</th>
                        <th class="border-b border-line px-4 py-3 text-left">{{ __('admin_users.login_link') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td class="border-b border-line px-4 py-3">{{ $user->id }}</td>
                            <td class="border-b border-line px-4 py-3">{{ $user->name }}</td>
                            <td class="border-b border-line px-4 py-3">{{ $user->email }}</td>
                            <td class="border-b border-line px-4 py-3">
                                {{ $user->is_admin ? '✔' : '' }}
                            </td>
                            <td class="border-b border-line px-4 py-3">
                                <div class="flex flex-wrap gap-2">
                                    <x-ui.button wire:click="generateLoginLink({{ $user->id }})" variant="secondary" type="button">{{ __('admin_users.issue') }}</x-ui.button>
                                    <x-ui.button wire:click="revokeLoginLinks({{ $user->id }})" variant="danger" type="button">{{ __('admin_users.revoke') }}</x-ui.button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

</div>
