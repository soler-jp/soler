<?php

namespace App\Livewire\Pages;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class ConsumptionTaxSummaryIndex extends Component
{
    public function render(): View
    {
        $fiscalYear = auth()->user()?->selectedBusinessUnit?->currentFiscalYear;

        return view('livewire.pages.consumption-tax-summary-index', [
            'fiscalYear' => $fiscalYear,
            'summary' => $fiscalYear?->calculateConsumptionTaxSummary(),
        ]);
    }
}
