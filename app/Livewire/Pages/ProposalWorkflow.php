<?php

namespace App\Livewire\Pages;

use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\ProposalBatch;
use App\Models\TransactionProposal;
use App\Services\ProposalBatchGenerator;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use JsonException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

#[Layout('layouts.app')]
class ProposalWorkflow extends Component
{
    public string $jsonInput = '';

    public ?int $activeBatchId = null;

    public ?int $activeProposalId = null;

    public ?string $errorMessage = null;

    public ?string $flashMessage = null;

    public function mount()
    {
        $user = auth()->user();
        $unit = $user?->selectedBusinessUnit;

        if ($unit === null || $unit->currentFiscalYear === null) {
            return redirect()->route('initialize');
        }

        abort_unless($unit->canAccess($user), 403);
    }

    public function render(): View
    {
        $activeProposal = $this->activeProposalId === null
            ? null
            : TransactionProposal::query()->with('proposalBatch')->find($this->activeProposalId);

        $activeBatch = $this->activeBatchId === null
            ? null
            : ProposalBatch::query()->find($this->activeBatchId);

        $currentFiscalYear = auth()->user()->selectedBusinessUnit?->currentFiscalYear;

        return view('livewire.pages.proposal-workflow', [
            'activeProposal' => $activeProposal,
            'activeBatch' => $activeBatch,
            'currentFiscalYear' => $currentFiscalYear,
            'remainingCount' => $activeBatch === null ? 0 : $this->remainingCount($activeBatch),
        ]);
    }

    public function submitJson(): void
    {
        $this->clearFeedback();

        try {
            $payload = $this->parseJson($this->jsonInput);
            $businessUnit = auth()->user()->selectedBusinessUnitOrFail();
            $this->assertAllDatesWithinCurrentFiscalYear($payload, $businessUnit);
            $batch = app(ProposalBatchGenerator::class)->generate($businessUnit, $payload, auth()->user());

            $this->jsonInput = '';
            $this->activeBatchId = $batch->id;
            $this->advanceToNextProposal($batch);
        } catch (ValidationException $exception) {
            $this->errorMessage = $this->firstValidationMessage($exception);
        } catch (JsonException $exception) {
            $this->errorMessage = __('proposals.workflow.errors.invalid_json');
        } catch (Throwable $throwable) {
            $this->errorMessage = $throwable->getMessage();
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertAllDatesWithinCurrentFiscalYear(array $payload, BusinessUnit $businessUnit): void
    {
        $currentFiscalYear = $businessUnit->currentFiscalYear;

        if ($currentFiscalYear === null) {
            throw ValidationException::withMessages([
                'json' => [__('proposals.workflow.errors.no_current_fiscal_year')],
            ]);
        }

        $transactions = $payload['transactions'] ?? null;

        if (! is_array($transactions)) {
            return;
        }

        foreach ($transactions as $transaction) {
            if (! is_array($transaction)) {
                continue;
            }

            $date = $transaction['date'] ?? null;

            if (! is_string($date) || $date === '') {
                continue;
            }

            $matched = FiscalYear::findForDate($businessUnit, $date);

            if ($matched === null || $matched->id !== $currentFiscalYear->id) {
                throw ValidationException::withMessages([
                    'json' => [__('proposals.workflow.errors.date_outside_current_year', [
                        'date' => $date,
                        'year' => (string) $currentFiscalYear->year,
                    ])],
                ]);
            }
        }
    }

    #[On('proposal-finalized')]
    public function onProposalFinalized(int $proposalId, string $outcome): void
    {
        $this->clearFeedback();

        $this->flashMessage = match ($outcome) {
            'approved' => __('proposals.review.messages.approved'),
            'rejected' => __('proposals.review.messages.rejected'),
            default => null,
        };

        if ($this->activeBatchId === null) {
            return;
        }

        $batch = ProposalBatch::query()->find($this->activeBatchId);

        if ($batch === null) {
            $this->resetActive();

            return;
        }

        $this->advanceToNextProposal($batch);
    }

    public function discardBatch(): void
    {
        $this->clearFeedback();
        $this->resetActive();
    }

    /**
     * @return array<string, mixed>
     */
    private function parseJson(string $input): array
    {
        $decoded = json_decode(trim($input), true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($decoded)) {
            throw new JsonException('JSON must decode to an object.');
        }

        return $decoded;
    }

    private function advanceToNextProposal(ProposalBatch $batch): void
    {
        $next = $batch->transactionProposals()
            ->where('status', TransactionProposal::STATUS_UNREVIEWED)
            ->orderBy('line_order')
            ->first();

        if ($next === null) {
            $this->activeProposalId = null;
            $this->flashMessage = __('proposals.workflow.messages.batch_completed');

            return;
        }

        $this->activeProposalId = $next->id;
    }

    private function remainingCount(ProposalBatch $batch): int
    {
        return $batch->transactionProposals()
            ->where('status', TransactionProposal::STATUS_UNREVIEWED)
            ->count();
    }

    private function resetActive(): void
    {
        $this->activeBatchId = null;
        $this->activeProposalId = null;
    }

    private function clearFeedback(): void
    {
        $this->errorMessage = null;
        $this->flashMessage = null;
    }

    private function firstValidationMessage(ValidationException $exception): string
    {
        foreach ($exception->errors() as $messages) {
            foreach ($messages as $message) {
                return $message;
            }
        }

        return $exception->getMessage();
    }
}
