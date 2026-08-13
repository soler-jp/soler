<?php

namespace App\Livewire\Pages;

use App\Models\BusinessUnit;
use App\Models\CreditCard;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CreditCardIndex extends Component
{
    public ?int $selectedCreditCardId = null;

    public function render(): View
    {
        $businessUnit = $this->selectedBusinessUnit();
        $cards = $this->cards($businessUnit);

        if ($this->selectedCreditCardId === null || ! collect($cards)->contains(fn (array $card): bool => $card['id'] === $this->selectedCreditCardId)) {
            $this->selectedCreditCardId = $cards[0]['id'] ?? null;
        }

        return view('livewire.pages.credit-card-index', [
            'cards' => $cards,
            'selectedCreditCard' => $this->selectedCreditCard($businessUnit),
        ]);
    }

    public function selectCreditCard(int $creditCardId): void
    {
        $businessUnit = $this->selectedBusinessUnit();

        if (! $businessUnit->creditCards()->where('is_active', true)->whereKey($creditCardId)->exists()) {
            return;
        }

        $this->selectedCreditCardId = $creditCardId;
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     name: string
     * }>
     */
    private function cards(BusinessUnit $businessUnit): array
    {
        return $businessUnit
            ->creditCards()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (CreditCard $creditCard): array => $this->buildCardRow($creditCard))
            ->all();
    }

    /**
     * @return array{
     *     id: int,
     *     name: string
     * }
     */
    private function buildCardRow(CreditCard $creditCard): array
    {
        return [
            'id' => $creditCard->id,
            'name' => $creditCard->name,
        ];
    }

    private function selectedBusinessUnit(): BusinessUnit
    {
        return auth()->user()->selectedBusinessUnitOrFail();
    }

    private function selectedCreditCard(BusinessUnit $businessUnit): ?CreditCard
    {
        if ($this->selectedCreditCardId === null) {
            return null;
        }

        return $businessUnit
            ->creditCards()
            ->where('is_active', true)
            ->find($this->selectedCreditCardId);
    }
}
