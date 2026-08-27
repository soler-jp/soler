<section class="space-y-6">
    <header class="space-y-1">
        <h2 class="text-lg font-semibold text-content">{{ __('mcp.tokens.heading') }}</h2>
        <p class="text-sm text-content-muted">{{ __('mcp.tokens.description') }}</p>
    </header>

    @if ($noticeMessage)
        <x-ui.alert variant="success">{{ $noticeMessage }}</x-ui.alert>
    @endif

    @if ($errors->has('businessUnit'))
        <x-ui.alert variant="danger">{{ $errors->first('businessUnit') }}</x-ui.alert>
    @endif

    @if ($plainTextToken)
        <x-ui.alert>
            <div class="space-y-2">
                <p class="font-semibold">{{ __('mcp.tokens.plain_text.heading') }}</p>
                <p>{{ __('mcp.tokens.plain_text.description') }}</p>
                <code class="block overflow-x-auto rounded-control border border-line bg-surface px-3 py-2 text-xs text-content">{{ $plainTextToken }}</code>
            </div>
        </x-ui.alert>
    @endif

    @if ($selectedBusinessUnit === null)
        <x-ui.alert variant="warning">{{ __('mcp.tokens.selected_business_unit_warning') }}</x-ui.alert>
    @endif

    <x-ui.card>
        <x-ui.card-header>{{ __('mcp.tokens.issue.heading') }}</x-ui.card-header>
        <x-ui.card-body class="space-y-5">
            <form wire:submit="issueToken" class="space-y-5">
                <div class="grid gap-4 md:grid-cols-2">
                    <x-ui.field
                        for="mcp-token-name"
                        :label="__('mcp.tokens.fields.name')"
                        :help="__('mcp.tokens.fields.name_help')"
                        :error="$errors->first('tokenName')"
                    >
                        <x-ui.input id="mcp-token-name" type="text" wire:model="tokenName" />
                    </x-ui.field>

                    <x-ui.field
                        for="mcp-token-expires-at"
                        :label="__('mcp.tokens.fields.expires_at')"
                        :help="__('mcp.tokens.fields.expires_at_help')"
                        :error="$errors->first('expiresAt')"
                    >
                        <x-ui.input id="mcp-token-expires-at" type="date" wire:model="expiresAt" />
                    </x-ui.field>
                </div>

                <x-ui.field
                    :label="__('mcp.tokens.fields.scope_years')"
                    :help="$selectedBusinessUnit ? __('mcp.tokens.fields.scope_years_help', ['business_unit' => $selectedBusinessUnit->name]) : __('mcp.tokens.fields.scope_years_without_business_unit')"
                    :error="$errors->first('scopeYears.0')"
                >
                    @if ($selectedBusinessUnit === null)
                        <div class="rounded-card border border-dashed border-line bg-surface-muted px-4 py-4 text-sm text-content-muted">
                            {{ __('mcp.tokens.issue.no_business_unit_selected') }}
                        </div>
                    @elseif ($availableFiscalYears->isEmpty())
                        <div class="rounded-card border border-dashed border-line bg-surface-muted px-4 py-4 text-sm text-content-muted">
                            {{ __('mcp.tokens.issue.no_fiscal_years') }}
                        </div>
                    @else
                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($availableFiscalYears as $fiscalYear)
                                <label class="flex items-center gap-3 rounded-card border border-line bg-surface px-4 py-3 text-sm text-content">
                                    <input
                                        type="checkbox"
                                        value="{{ $fiscalYear->year }}"
                                        wire:model="scopeYears"
                                        class="h-4 w-4 rounded border-line text-action-primary focus:ring-focus"
                                    >
                                    <span>{{ __('mcp.tokens.issue.scope_year_label', ['year' => $fiscalYear->year]) }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </x-ui.field>

                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.button type="submit" variant="confirm" wire:loading.attr="disabled" :disabled="$selectedBusinessUnit === null">
                        <span wire:loading.remove wire:target="issueToken">{{ __('mcp.tokens.actions.issue') }}</span>
                        <span wire:loading wire:target="issueToken">{{ __('mcp.tokens.actions.issuing') }}</span>
                    </x-ui.button>
                </div>
            </form>
        </x-ui.card-body>
    </x-ui.card>

    <x-ui.card>
        <x-ui.card-header>{{ __('mcp.tokens.connection.heading') }}</x-ui.card-header>
        <x-ui.card-body class="space-y-3 text-sm">
            <div class="space-y-1">
                <p class="font-semibold text-content">{{ __('mcp.tokens.connection.endpoint_label') }}</p>
                <code class="block overflow-x-auto rounded-control border border-line bg-surface px-3 py-2 text-xs text-content">{{ route('mcp.soler') }}</code>
            </div>
            <div class="space-y-1">
                <p class="font-semibold text-content">{{ __('mcp.tokens.connection.header_label') }}</p>
                <code class="block overflow-x-auto rounded-control border border-line bg-surface px-3 py-2 text-xs text-content">Authorization: Bearer &lt;token&gt;</code>
            </div>
            <p class="text-content-muted">{{ __('mcp.tokens.connection.description') }}</p>
        </x-ui.card-body>
    </x-ui.card>

    <x-ui.card>
        <x-ui.card-header>{{ __('mcp.tokens.list.heading') }}</x-ui.card-header>
        <x-ui.card-body class="space-y-4">
            <x-ui.table variant="fill">
                <thead class="bg-surface-muted">
                    <tr>
                        <x-ui.table.th>{{ __('mcp.tokens.list.columns.name') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('mcp.tokens.list.columns.business_unit') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('mcp.tokens.list.columns.scope') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('mcp.tokens.list.columns.expires_at') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('mcp.tokens.list.columns.last_used_at') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('mcp.tokens.list.columns.status') }}</x-ui.table.th>
                        <x-ui.table.th align="right">{{ __('mcp.tokens.list.columns.actions') }}</x-ui.table.th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tokens as $token)
                        <tr wire:key="mcp-token-{{ $token->id }}">
                            <x-ui.table.td>
                                <div class="space-y-1">
                                    <p class="font-semibold">{{ $token->name }}</p>
                                    <p class="text-xs text-content-muted">{{ __('mcp.tokens.list.created_at', ['date' => $token->created_at->format('Y-m-d H:i')]) }}</p>
                                </div>
                            </x-ui.table.td>
                            <x-ui.table.td>
                                {{ $token->businessUnit->name }}
                            </x-ui.table.td>
                            <x-ui.table.td>
                                @if ($token->scope_years === null)
                                    {{ __('mcp.tokens.scope.all') }}
                                @else
                                    {{ implode(' / ', array_map(fn (int $year): string => __('mcp.tokens.issue.scope_year_label', ['year' => $year]), $token->scope_years)) }}
                                @endif
                            </x-ui.table.td>
                            <x-ui.table.td>
                                {{ $token->expires_at?->format('Y-m-d') ?? __('mcp.tokens.expires_at.none') }}
                            </x-ui.table.td>
                            <x-ui.table.td>
                                {{ $token->last_used_at?->format('Y-m-d H:i') ?? __('mcp.tokens.last_used_at.never') }}
                            </x-ui.table.td>
                            <x-ui.table.td>
                                @if ($token->revoked_at)
                                    <span class="inline-flex rounded-control border border-status-danger-border bg-status-danger px-2 py-1 text-xs font-semibold text-status-danger-fg">
                                        {{ __('mcp.tokens.status.revoked') }}
                                    </span>
                                @elseif ($token->expires_at && ! $token->expires_at->isFuture())
                                    <span class="inline-flex rounded-control border border-status-warning-border bg-status-warning px-2 py-1 text-xs font-semibold text-status-warning-fg">
                                        {{ __('mcp.tokens.status.expired') }}
                                    </span>
                                @else
                                    <span class="inline-flex rounded-control border border-status-success-border bg-status-success px-2 py-1 text-xs font-semibold text-status-success-fg">
                                        {{ __('mcp.tokens.status.active') }}
                                    </span>
                                @endif
                            </x-ui.table.td>
                            <x-ui.table.td align="right">
                                @if ($token->revoked_at === null && $token->isUsable())
                                    <x-ui.button
                                        type="button"
                                        variant="danger"
                                        wire:click="revokeToken({{ $token->id }})"
                                        wire:loading.attr="disabled"
                                    >
                                        {{ __('mcp.tokens.actions.revoke') }}
                                    </x-ui.button>
                                @endif
                            </x-ui.table.td>
                        </tr>
                    @empty
                        <tr>
                            <x-ui.table.td colspan="7" class="py-10 text-center text-content-muted">
                                {{ __('mcp.tokens.list.empty') }}
                            </x-ui.table.td>
                        </tr>
                    @endforelse
                </tbody>
            </x-ui.table>
        </x-ui.card-body>
    </x-ui.card>
</section>
