<?php

namespace App\Livewire\Profile;

use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\McpAccessToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class McpAccessTokenManager extends Component
{
    public string $tokenName = '';

    public string $expiresAt = '';

    /**
     * @var array<int, int|string>
     */
    public array $scopeYears = [];

    #[Locked]
    public ?string $plainTextToken = null;

    public ?string $noticeMessage = null;

    public function issueToken(): void
    {
        $user = auth()->user();
        $businessUnit = $this->selectedBusinessUnit();

        abort_unless($user instanceof User, 403);

        if (! $businessUnit instanceof BusinessUnit) {
            $this->addError('businessUnit', __('mcp.tokens.validation.business_unit_required'));

            return;
        }

        $validated = $this->validate($this->rules(), $this->messages());

        $scopeYears = collect($validated['scopeYears'] ?? [])
            ->map(fn (int|string $year): int => (int) $year)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $issued = McpAccessToken::issue(
            $user,
            $businessUnit,
            $validated['tokenName'],
            $scopeYears === [] ? null : $scopeYears,
            filled($validated['expiresAt'] ?? null)
                ? CarbonImmutable::parse($validated['expiresAt'])->endOfDay()
                : null,
        );

        $this->plainTextToken = $issued['plainTextToken'];
        $this->noticeMessage = __('mcp.tokens.messages.issued');
        $this->reset('tokenName', 'expiresAt', 'scopeYears');
        $this->resetValidation();
    }

    public function revokeToken(int $tokenId): void
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        $token = $user->mcpAccessTokens()->findOrFail($tokenId);

        if ($token->revoked_at === null) {
            $token->revoke();
        }

        $this->plainTextToken = null;
        $this->noticeMessage = __('mcp.tokens.messages.revoked');
    }

    public function render(): View
    {
        return view('livewire.profile.mcp-access-token-manager', [
            'availableFiscalYears' => $this->availableFiscalYears(),
            'selectedBusinessUnit' => $this->selectedBusinessUnit(),
            'tokens' => $this->tokens(),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'tokenName' => ['required', 'string', 'max:255'],
            'expiresAt' => ['nullable', 'date', 'after_or_equal:today'],
            'scopeYears' => ['array'],
            'scopeYears.*' => ['integer', Rule::in($this->availableFiscalYears()->pluck('year')->all())],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'tokenName.required' => __('mcp.tokens.validation.name_required'),
            'tokenName.max' => __('mcp.tokens.validation.name_max'),
            'expiresAt.date' => __('mcp.tokens.validation.expires_at_date'),
            'expiresAt.after_or_equal' => __('mcp.tokens.validation.expires_at_after_or_equal'),
            'scopeYears.*.in' => __('mcp.tokens.validation.scope_years_in'),
        ];
    }

    private function selectedBusinessUnit(): ?BusinessUnit
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return null;
        }

        return $user->selectedBusinessUnit;
    }

    /**
     * @return Collection<int, McpAccessToken>
     */
    private function tokens(): Collection
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return collect();
        }

        return $user->mcpAccessTokens()
            ->with('businessUnit')
            ->latest()
            ->get();
    }

    /**
     * @return Collection<int, FiscalYear>
     */
    private function availableFiscalYears(): Collection
    {
        $businessUnit = $this->selectedBusinessUnit();

        if (! $businessUnit instanceof BusinessUnit) {
            return collect();
        }

        return $businessUnit->fiscalYears()
            ->orderByDesc('year')
            ->get();
    }
}
