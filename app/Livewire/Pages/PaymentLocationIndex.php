<?php

namespace App\Livewire\Pages;

use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use LogicException;

class PaymentLocationIndex extends Component
{
    /**
     * @return array<int, array<string, mixed>>
     */
    private function sections(): array
    {
        return [
            [
                'key' => 'business_bank',
                'title' => __('payment_locations.sections.business_bank.title'),
                'form_kind' => 'livewire_business_bank',
            ],
            [
                'key' => 'business_cash',
                'title' => __('payment_locations.sections.business_cash.title'),
                'form_kind' => 'livewire_cash_on_hand',
            ],
            [
                'key' => 'business_credit_card',
                'title' => __('payment_locations.sections.business_credit_card.title'),
                'form_kind' => 'livewire_business_credit_card',
            ],
            [
                'key' => 'private_bank',
                'title' => __('payment_locations.sections.private_bank.title'),
                'form_kind' => 'livewire_private_bank',
            ],
            [
                'key' => 'private_cash',
                'title' => __('payment_locations.sections.private_cash.title'),
                'form_kind' => 'livewire_private_cash',
            ],
            [
                'key' => 'private_credit_card',
                'title' => __('payment_locations.sections.private_credit_card.title'),
                'form_kind' => 'livewire_private_credit_card',
            ],
        ];
    }

    public function render(): View
    {
        return view('livewire.pages.payment-location-index', [
            'sections' => $this->sections(),
            'selectedBusinessUnit' => $this->selectedBusinessUnit(),
            'selectedFiscalYear' => $this->selectedFiscalYear(),
        ]);
    }

    private function selectedBusinessUnit(): ?BusinessUnit
    {
        return $this->currentUser()->selectedBusinessUnit;
    }

    private function selectedFiscalYear(): ?FiscalYear
    {
        return $this->selectedBusinessUnit()?->currentFiscalYear;
    }

    private function currentUser(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new LogicException('PaymentLocationIndex は認証済みユーザーからのみ利用できます。');
        }

        return $user;
    }
}
