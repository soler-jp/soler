<?php

namespace App\Models;

use App\Auditing\AuditChanges;
use App\Auditing\AuditContext;
use App\Auditing\AuditEvent;
use App\Auditing\AuditTarget;
use App\Auditing\AuditTargetRole;
use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Contracts\ResolvesBusinessUnit;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Transaction extends Model implements ResolvesBusinessUnit
{
    use AuthorizesBusinessUnitAccess;
    use HasFactory;

    public const BUSINESS_RATIO_STATE_NOT_ALLOCATED = 'not_allocated';

    public const BUSINESS_RATIO_STATE_UNIFORM = 'uniform';

    public const BUSINESS_RATIO_STATE_MIXED = 'mixed';

    public const ADJUSTING_ENTRY_TYPE_INVENTORY_CLOSING = 'inventory_closing';

    public const ADJUSTING_ENTRY_TYPE_DEPRECIATION = 'depreciation';

    public const OPENING_ENTRY_TYPE_GENERAL = 'general';

    public const OPENING_ENTRY_TYPE_FIXED_ASSET = 'fixed_asset';

    public const KIND_REVENUE = 'revenue';

    public const KIND_EXPENSE = 'expense';

    public const KIND_PURCHASE = 'purchase';

    public const KIND_TRANSFER = 'transfer';

    private const PURCHASE_ACCOUNT_NAME = '仕入金額';

    protected $fillable = [
        'fiscal_year_id',
        'date',
        'description',
        'remarks',
        'is_opening_entry',
        'opening_entry_type',
        'is_adjusting_entry',
        'adjusting_entry_type',
        'is_planned',
        'is_skipped',
        'recurring_transaction_plan_id',
        'counterparty_id',
        'settled_transaction_id',
        'created_by',
        'credit_card_import_batch_id',
        'revised_from_transaction_id',
        'revision_reason',
        'is_active',
        'deactivated_at',
        'deactivated_by',
        'deactivation_reason',
    ];

    protected $casts = [
        'date' => 'date',
        'is_opening_entry' => 'boolean',
        'is_adjusting_entry' => 'boolean',
        'is_planned' => 'boolean',
        'is_skipped' => 'boolean',
        'is_active' => 'boolean',
        'deactivated_at' => 'datetime',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    private ?string $resolvedKind = null;

    /**
     * 会計年度
     */
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function resolveBusinessUnit(): BusinessUnit
    {
        $this->loadMissing('fiscalYear.businessUnit');

        return $this->fiscalYear->businessUnit;
    }

    /**
     * 登録者（nullable）
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deactivator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deactivated_by');
    }

    public function creditCardImportBatch(): BelongsTo
    {
        return $this->belongsTo(CreditCardImportBatch::class, 'credit_card_import_batch_id');
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class);
    }

    public function settledTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'settled_transaction_id');
    }

    /**
     * この取引に属する仕訳明細
     */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    public function depreciationEntries(): HasMany
    {
        return $this->hasMany(DepreciationEntry::class);
    }

    /**
     * この取引が期首金額の計上に使われている DepreciationEntry (opening_transaction_id FK).
     */
    public function openingDepreciationEntries(): HasMany
    {
        return $this->hasMany(DepreciationEntry::class, 'opening_transaction_id');
    }

    /**
     * この取引が取得仕訳として紐付いている FixedAsset (acquisition_transaction_id FK).
     */
    public function acquiredFixedAsset(): HasOne
    {
        return $this->hasOne(FixedAsset::class, 'acquisition_transaction_id');
    }

    public function creditCardStatementLines(): HasMany
    {
        return $this->hasMany(CreditCardStatementLine::class);
    }

    public function recurringTransactionPlan(): BelongsTo
    {
        return $this->belongsTo(RecurringTransactionPlan::class);
    }

    public function settlementTransactions(): HasMany
    {
        return $this->hasMany(self::class, 'settled_transaction_id');
    }

    public function revisedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revised_from_transaction_id');
    }

    public function revision(): HasOne
    {
        return $this->hasOne(self::class, 'revised_from_transaction_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }

    /**
     * 表示用の伝票番号（例: 2025-0032）
     */
    public function getDisplayNumberAttribute(): string
    {
        $year = $this->fiscalYear->year ?? '----';
        $number = str_pad($this->entry_number ?? 0, 4, '0', STR_PAD_LEFT);

        return "{$year}-{$number}";
    }

    /**
     * モデルイベント：作成時に連番を自動採番
     */
    protected static function booted(): void
    {
        static::deleting(function (Transaction $transaction): void {
            $transaction->journalEntries()->delete();
        });

        static::creating(function (Transaction $transaction) {
            if (! $transaction->fiscal_year_id) {
                throw new \Exception('fiscal_year_id は必須です');
            }

            // 同一年度内で最大番号＋1を採番（排他制御）
            $max = DB::table('transactions')
                ->where('fiscal_year_id', $transaction->fiscal_year_id)
                ->lockForUpdate()
                ->max('entry_number');

            $transaction->entry_number = ($max ?? 0) + 1;
        });
    }

    public function getTotalAmountAttribute(): int
    {
        return $this->journalEntries->where('type', 'credit')->sum('net_amount');
    }

    public function getIsSinglePairAttribute(): bool
    {
        $entries = $this->relationLoaded('journalEntries')
            ? $this->journalEntries
            : $this->loadMissing('journalEntries')->journalEntries;

        if ($entries->count() !== 2) {
            return false;
        }

        $debitCount = $entries->where('type', JournalEntry::TYPE_DEBIT)->count();
        $creditCount = $entries->where('type', JournalEntry::TYPE_CREDIT)->count();

        return $debitCount === 1 && $creditCount === 1;
    }

    public function getBusinessRatioAttribute(): ?int
    {
        if ($this->business_ratio_state !== self::BUSINESS_RATIO_STATE_UNIFORM) {
            return null;
        }

        return (int) $this->businessRatioValues()->first();
    }

    public function getBusinessExpenseAmountAttribute(): int
    {
        $businessRatio = $this->business_ratio;

        if ($businessRatio === null) {
            return $this->total_amount;
        }

        return intdiv($this->total_amount * $businessRatio, 100);
    }

    public function getBusinessRatioStateAttribute(): string
    {
        $businessRatioValues = $this->businessRatioValues();

        if ($businessRatioValues->isEmpty()) {
            return self::BUSINESS_RATIO_STATE_NOT_ALLOCATED;
        }

        if ($businessRatioValues->count() === 1) {
            return self::BUSINESS_RATIO_STATE_UNIFORM;
        }

        return self::BUSINESS_RATIO_STATE_MIXED;
    }

    /**
     * この Transaction が TransactionRevisor::revise() で修正できる状態か。
     * UI（一覧の編集ボタンの出し分け等）と Service の判定で共通して使う。
     * 詳細な理由は revisionBlockedReason() を参照。
     */
    public function isRevisable(): bool
    {
        return $this->revisionBlockedReason() === null;
    }

    /**
     * 修正がブロックされる場合、その理由を返す。修正できる場合は null。
     * UI の tooltip や Service 側の throw メッセージの source of truth。
     *
     * baseRevisionBlockedReason (共通の禁則) と serviceLockedReason
     * (専用サービス経由のみ変更可) の両方を合成する。
     */
    public function revisionBlockedReason(): ?string
    {
        return $this->baseRevisionBlockedReason() ?? $this->serviceLockedReason();
    }

    /**
     * サービス経由のロックを除いた、共通の revision 禁則理由を返す。
     * TransactionRevisor が bypassServiceLock=true で呼ばれた際に使う。
     */
    public function baseRevisionBlockedReason(): ?string
    {
        if (! $this->is_active) {
            return '無効化済みの取引は修正できません。';
        }

        if ($this->is_planned) {
            return '予定取引はこの修正機能の対象外です。';
        }

        if ($this->is_adjusting_entry) {
            return '決算整理仕訳はこの修正機能の対象外です。';
        }

        if ($this->recurring_transaction_plan_id !== null) {
            return '定期取引計画由来の取引はこの修正機能の対象外です。';
        }

        if ($this->credit_card_import_batch_id !== null) {
            return 'クレジットカード取込由来の取引はこの修正機能の対象外です。';
        }

        if ($this->depreciationEntries()->exists()) {
            return '減価償却仕訳はこの修正機能の対象外です。';
        }

        if ($this->fiscalYear?->is_closed) {
            return '決算済みの会計年度に属する取引は修正できません。';
        }

        // 「すでに修正されている」ケースは修正時点で is_active=false になっているので、
        // 上の is_active チェックで捕捉される。ここでは重ねて判定しない。

        return null;
    }

    /**
     * 特定のドメインサービス経由のみ変更を許すべき tx か判定し、
     * ブロック理由を返す。該当しなければ null。
     *
     * 取得仕訳 (FixedAsset.acquisition_transaction_id で参照) と
     * 固定資産専用の期首仕訳 (opening_entry_type='fixed_asset') が対象。
     * (期末減価償却仕訳は is_adjusting_entry / depreciationEntries で
     *  baseRevisionBlockedReason 側が既に捕捉している)
     */
    public function serviceLockedReason(): ?string
    {
        if ($this->opening_entry_type === self::OPENING_ENTRY_TYPE_FIXED_ASSET) {
            return '固定資産の期首仕訳は DepreciationService 経由でのみ変更できます。';
        }

        if ($this->acquiredFixedAsset()->exists()) {
            return '取得仕訳は FixedAsset の更新経由でのみ変更できます。';
        }

        return null;
    }

    public function deactivate(User $actor, ?string $reason = null): void
    {
        $this->authorizeBusinessUnitAccess($this, $actor, 'この取引を無効化する権限がありません。');

        if (! $this->is_active) {
            return;
        }

        if ($this->fiscalYear?->is_closed) {
            throw new \InvalidArgumentException('決算済みの会計年度に属する取引は無効化できません。');
        }

        DB::transaction(function () use ($actor, $reason) {
            AuditContext::within(AuditEvent::TransactionDeactivated, function () use ($actor, $reason): void {
                $this->forceFill([
                    'is_active' => false,
                    'deactivated_at' => now(),
                    'deactivated_by' => $actor->id,
                    'deactivation_reason' => $reason,
                ])->save();

                app(AuditLogger::class)->record(
                    event: AuditEvent::TransactionDeactivated,
                    targets: [
                        new AuditTarget(AuditTargetRole::Subject, $this),
                    ],
                    actor: $actor,
                    changes: AuditChanges::forTransactionDeactivated($this),
                    reason: $reason,
                );
            });
        });
    }

    public function getCreditAccountsLabelAttribute(): string
    {
        return $this->journalEntries
            ->where('type', 'credit')
            ->map(fn ($entry) => $entry->subAccount->account->name.' / '.$entry->subAccount->name)
            ->unique()
            ->implode(', ');
    }

    /**
     * @return Collection<int, JournalEntry>
     */
    public function debitJournalEntries(): Collection
    {
        return $this->journalEntries->where('type', JournalEntry::TYPE_DEBIT)->values();
    }

    /**
     * @return Collection<int, JournalEntry>
     */
    public function creditJournalEntries(): Collection
    {
        return $this->journalEntries->where('type', JournalEntry::TYPE_CREDIT)->values();
    }

    public function getDebitSummaryAttribute(): string
    {
        return $this->journalEntrySummary($this->debitJournalEntries());
    }

    public function getCreditSummaryAttribute(): string
    {
        return $this->journalEntrySummary($this->creditJournalEntries());
    }

    /**
     * 仕訳一覧などで行単位のカラーリングに使う分類。
     * purchase > revenue > expense > transfer の優先順で判定する。
     * 同一インスタンスで複数回参照される想定なのでメモ化する。
     */
    public function getKindAttribute(): string
    {
        return $this->resolvedKind ??= $this->resolveKind();
    }

    private function resolveKind(): string
    {
        $entries = $this->relationLoaded('journalEntries')
            ? $this->journalEntries
            : $this->loadMissing('journalEntries.subAccount.account')->journalEntries;

        $accountNames = $entries->map(fn (JournalEntry $entry) => $entry->subAccount?->account?->name);
        $accountTypes = $entries->map(fn (JournalEntry $entry) => $entry->subAccount?->account?->type);

        if ($accountNames->contains(self::PURCHASE_ACCOUNT_NAME)) {
            return self::KIND_PURCHASE;
        }

        if ($accountTypes->contains(Account::TYPE_REVENUE)) {
            return self::KIND_REVENUE;
        }

        if ($accountTypes->contains(Account::TYPE_EXPENSE)) {
            return self::KIND_EXPENSE;
        }

        return self::KIND_TRANSFER;
    }

    public function getJournalTaxTypeSummaryAttribute(): string
    {
        $labels = $this->journalEntries
            ->pluck('tax_type')
            ->filter()
            ->unique()
            ->map(fn (string $taxType): string => match ($taxType) {
                JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
                JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
                JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10,
                JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10 => '10%',
                JournalEntry::TAX_TYPE_TAXABLE_SALES_8,
                JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8 => '8%',
                JournalEntry::TAX_TYPE_EXEMPT => '非課税',
                JournalEntry::TAX_TYPE_OUT_OF_SCOPE => '不課税',
                JournalEntry::TAX_TYPE_ZERO_RATED => '免税',
                default => $taxType,
            })
            ->values();

        if ($labels->isEmpty()) {
            return '-';
        }

        return $labels->implode(' / ');
    }

    /**
     * @return Collection<int, int>
     */
    protected function businessRatioValues(): Collection
    {
        $journalEntries = $this->relationLoaded('journalEntries')
            ? $this->journalEntries
            : $this->loadMissing('journalEntries')->journalEntries;

        return $journalEntries
            ->where('type', JournalEntry::TYPE_DEBIT)
            ->pluck('business_ratio')
            ->filter(fn ($businessRatio) => $businessRatio !== null)
            ->unique()
            ->values();
    }

    /**
     * @param  Collection<int, JournalEntry>  $journalEntries
     */
    private function journalEntrySummary(Collection $journalEntries): string
    {
        return $journalEntries
            ->map(function (JournalEntry $journalEntry): string {
                $accountName = $journalEntry->subAccount->account->name;
                $subAccountName = $journalEntry->subAccount->name;

                if ($subAccountName !== $accountName) {
                    $accountName .= ' / '.$subAccountName;
                }

                return sprintf('%s %s', $accountName, number_format($journalEntry->gross_amount));
            })
            ->implode(' / ');
    }
}
