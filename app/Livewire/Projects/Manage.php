<?php

namespace App\Livewire\Projects;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\Counterparty;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Manage extends Component
{
    use AuthorizesBusinessUnitAccess;

    public ?int $editingId = null;

    public string $name = '';

    public ?int $counterpartyId = null;

    public string $notes = '';

    public ?string $noticeMessage = null;

    public bool $showPayoutCounterparties = false;

    public function save(): void
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $this->authorizeBusinessUnitAccess($unit, auth()->user());
        // name の一意性・counterparty の所属は BU にスコープする。
        // これらを外すと、他 BU の counterparty を紐付けたり、同一 BU 内で重複名を
        // 登録して DB unique 制約違反 (QueryException) を発生させ得る。
        $data = $this->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('projects', 'name')
                    ->where('business_unit_id', $unit->id)
                    ->ignore($this->editingId),
            ],
            'counterpartyId' => [
                'required',
                'integer',
                Rule::exists('counterparties', 'id')->where('business_unit_id', $unit->id),
            ],
            'notes' => ['nullable', 'string'],
        ]);
        $project = $this->editingId ? $this->project($this->editingId) : new Project;
        if ($project->exists) {
            $this->authorizeBusinessUnitAccess($project, auth()->user());
        }
        $project->fill([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $data['counterpartyId'],
            'name' => $data['name'],
            'notes' => $data['notes'] ?: null,
        ])->save();
        $wasEditing = $this->editingId !== null;
        $this->cancel();
        $this->noticeMessage = __('projects.notices.'.($wasEditing ? 'updated' : 'created'));
    }

    public function edit(int $id): void
    {
        $project = $this->project($id);
        $this->authorizeBusinessUnitAccess($project, auth()->user());
        $this->editingId = $id;
        $this->name = $project->name;
        $this->counterpartyId = $project->counterparty_id;
        $this->notes = (string) $project->notes;

        // 編集対象の取引先が payout グループ (expand 内) にいる場合は自動展開しないと
        // 選択済みチップが見えなくなる。
        $counterparty = $project->counterparty;
        if ($counterparty !== null && $counterparty->transaction_tendency === Counterparty::TRANSACTION_TENDENCY_MAINLY_PAYOUT) {
            $this->showPayoutCounterparties = true;
        }
    }

    public function cancel(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->counterpartyId = null;
        $this->notes = '';
        $this->showPayoutCounterparties = false;
        $this->resetErrorBag();
    }

    public function delete(int $id): void
    {
        $project = $this->project($id);
        $this->authorizeBusinessUnitAccess($project, auth()->user());
        $project->delete();
        $this->noticeMessage = __('projects.notices.deleted');
    }

    public function selectCounterparty(int $id): void
    {
        $this->counterpartyId = $id;
    }

    public function togglePayoutCounterpartiesExpanded(): void
    {
        $this->showPayoutCounterparties = ! $this->showPayoutCounterparties;
    }

    public function render(): View
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $grouped = Counterparty::groupedByTransactionTendencyFor($unit);

        // 「expenses (MAINLY_PAYOUT)」は expand しないと出さない。
        // それ以外 (revenue / mixed / unused) を default 表示。
        $defaultCounterparties = collect()
            ->concat($grouped[Counterparty::TRANSACTION_TENDENCY_MAINLY_REVENUE])
            ->concat($grouped[Counterparty::TRANSACTION_TENDENCY_MIXED])
            ->concat($grouped[Counterparty::TRANSACTION_TENDENCY_UNUSED])
            ->sortBy('name')
            ->values();
        $payoutCounterparties = $grouped[Counterparty::TRANSACTION_TENDENCY_MAINLY_PAYOUT];

        return view('livewire.projects.manage', [
            'projects' => $unit->projects()->with('counterparty')->orderBy('name')->get(),
            'defaultCounterparties' => $defaultCounterparties,
            'payoutCounterparties' => $payoutCounterparties,
        ]);
    }

    private function project(int $id): Project
    {
        return auth()->user()->selectedBusinessUnitOrFail()->projects()->findOrFail($id);
    }
}
