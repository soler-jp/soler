<?php

namespace App\Models;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Contracts\ResolvesBusinessUnit;
use App\Services\CounterpartySummaryCalculator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class Counterparty extends Model implements ResolvesBusinessUnit
{
    use AuthorizesBusinessUnitAccess;
    use HasFactory;

    // FIXME: 名称の一意性は現在アプリケーション層の存在確認に依存しており、
    // 同一 business_unit_id 内で並行作成されると race condition で重複登録が起こり得る。
    // 根本対応では counterparties に (business_unit_id, name) の unique 制約を追加し、
    // 既存データの重複解消後に Livewire CRUD / TransactionRegistrar / 作成用 Livewire
    // コンポーネントの各作成経路で制約違反を一貫して扱う必要がある。
    public const QUALIFICATION_STATUS_UNKNOWN = 'unknown';

    public const QUALIFICATION_STATUS_QUALIFIED = 'qualified';

    public const QUALIFICATION_STATUS_NON_QUALIFIED = 'non_qualified';

    public const QUALIFICATION_STATUSES = [
        self::QUALIFICATION_STATUS_UNKNOWN,
        self::QUALIFICATION_STATUS_QUALIFIED,
        self::QUALIFICATION_STATUS_NON_QUALIFIED,
    ];

    public const MUTABLE_QUALIFICATION_STATUSES = [
        self::QUALIFICATION_STATUS_QUALIFIED,
        self::QUALIFICATION_STATUS_NON_QUALIFIED,
    ];

    // 全期間の Transaction 件数から導出する取引相手の取引傾向。
    // 判定は revenue 件数 vs (expense + purchase) 件数。
    public const TRANSACTION_TENDENCY_MAINLY_REVENUE = 'mainly_revenue';

    public const TRANSACTION_TENDENCY_MAINLY_PAYOUT = 'mainly_payout';

    public const TRANSACTION_TENDENCY_MIXED = 'mixed';

    public const TRANSACTION_TENDENCY_UNUSED = 'unused';

    public const TRANSACTION_TENDENCIES = [
        self::TRANSACTION_TENDENCY_MAINLY_REVENUE,
        self::TRANSACTION_TENDENCY_MAINLY_PAYOUT,
        self::TRANSACTION_TENDENCY_MIXED,
        self::TRANSACTION_TENDENCY_UNUSED,
    ];

    protected $fillable = [
        'business_unit_id',
        'name',
        'formal_name',
        'registration_number',
        'qualification_status',
        'notes',
    ];

    protected $attributes = [
        'qualification_status' => self::QUALIFICATION_STATUS_UNKNOWN,
    ];

    protected static function booted(): void
    {
        static::created(function (Counterparty $counterparty): void {
            $counterparty->recordQualificationEvent();
        });

        static::updated(function (Counterparty $counterparty): void {
            if ($counterparty->wasChanged('qualification_status')) {
                $counterparty->recordQualificationEvent();
            }
        });
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function resolveBusinessUnit(): BusinessUnit
    {
        $this->loadMissing('businessUnit');

        return $this->businessUnit;
    }

    public function qualificationEvents(): HasMany
    {
        return $this->hasMany(CounterpartyQualificationEvent::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function recurringTransactionPlans(): HasMany
    {
        return $this->hasMany(RecurringTransactionPlan::class);
    }

    /**
     * 全期間の Transaction 件数から取引相手の取引傾向を返す。
     * これは Counterparty 自身に固定された属性ではなく、実際の取引実績からの推定値である点に注意。
     *
     * 判定対象は「有効かつ本日以前の日付」の Transaction に限る（無効化されたもの、
     * 未来日の予定取引は主用途の実績としては数えない）。
     * Transaction::kind は JournalEntry 由来のアクセサなので PHP 側で数える。
     */
    public function getTransactionTendencyAttribute(): string
    {
        $today = now()->toDateString();

        if ($this->relationLoaded('transactions')) {
            $transactions = $this->transactions;
            // 深部関連が抜けていると kind 参照で N+1 が発生するため補填する。
            // すべてロード済みなら loadMissing は no-op。
            $transactions->loadMissing('journalEntries.subAccount.account');
        } else {
            $transactions = $this->transactions()
                ->active()
                ->where('date', '<=', $today)
                ->with('journalEntries.subAccount.account')
                ->get();
        }

        $revenue = 0;
        $payout = 0;

        foreach ($transactions as $transaction) {
            // eager load 済み経路は caller のフィルタ有無に依存しないよう PHP 側でも再フィルタする。
            if (! $transaction->is_active) {
                continue;
            }
            if ($transaction->date->format('Y-m-d') > $today) {
                continue;
            }

            $kind = $transaction->kind;

            if ($kind === Transaction::KIND_REVENUE) {
                $revenue++;
            } elseif ($kind === Transaction::KIND_EXPENSE || $kind === Transaction::KIND_PURCHASE) {
                $payout++;
            }
            // KIND_TRANSFER (振替) は取引相手の主用途判定の対象外として意図的にスキップする。
            // 新規 kind を追加した際は、このロジックが暗黙に「対象外」扱いする点に留意すること。
        }

        if ($revenue === 0 && $payout === 0) {
            return self::TRANSACTION_TENDENCY_UNUSED;
        }

        if ($revenue === $payout) {
            return self::TRANSACTION_TENDENCY_MIXED;
        }

        return $payout > $revenue
            ? self::TRANSACTION_TENDENCY_MAINLY_PAYOUT
            : self::TRANSACTION_TENDENCY_MAINLY_REVENUE;
    }

    /**
     * 指定 BusinessUnit の取引相手を transaction_tendency ごとにグループ化して返す。
     * TRANSACTION_TENDENCIES の全キーを含み、該当なしのキーは空 Collection を返す。
     *
     * @return Collection<string, Collection<int, self>>
     */
    public static function groupedByTransactionTendencyFor(BusinessUnit $businessUnit): Collection
    {
        $today = now()->toDateString();

        $counterparties = $businessUnit->counterparties()
            ->with(['transactions' => fn ($query) => $query
                ->active()
                ->where('date', '<=', $today)
                ->with('journalEntries.subAccount.account'),
            ])
            ->orderBy('name')
            ->get()
            ->groupBy(fn (self $counterparty): string => $counterparty->transaction_tendency);

        $defaults = collect(self::TRANSACTION_TENDENCIES)
            ->mapWithKeys(fn (string $role): array => [$role => collect()]);

        return $defaults->merge($counterparties);
    }

    /**
     * @return array{
     *     all: array{
     *         expense: array{accounts: array<int, array{account_id: int, account_name: string, amount: int}>, total_amount: int},
     *         income: array{accounts: array<int, array{account_id: int, account_name: string, amount: int}>, total_amount: int}
     *     },
     *     fiscal_years: array<int, array{
     *         expense: array{accounts: array<int, array{account_id: int, account_name: string, amount: int}>, total_amount: int},
     *         income: array{accounts: array<int, array{account_id: int, account_name: string, amount: int}>, total_amount: int}
     *     }>
     * }
     */
    public function calculateAmountSummary(): array
    {
        return app(CounterpartySummaryCalculator::class)->calculate($this);
    }

    /**
     * @return array{
     *     expense: array{accounts: array<int, array{account_id: int, account_name: string, amount: int}>, total_amount: int},
     *     income: array{accounts: array<int, array{account_id: int, account_name: string, amount: int}>, total_amount: int}
     * }
     */
    public function calculateAmountSummaryForFiscalYear(int $fiscalYear): array
    {
        return app(CounterpartySummaryCalculator::class)->calculateForFiscalYear($this, $fiscalYear);
    }

    public function setQualificationStatus(string $qualificationStatus, User $actor, ?Carbon $effectiveFrom = null): void
    {
        $this->authorizeBusinessUnitAccess($this, $actor, 'この取引先の適格判定状態を変更する権限がありません。');

        if (! in_array($qualificationStatus, self::MUTABLE_QUALIFICATION_STATUSES, true)) {
            throw new InvalidArgumentException('unknown には変更できません。');
        }

        $this->forceFill([
            'qualification_status' => $qualificationStatus,
        ]);

        if ($effectiveFrom === null) {
            $this->save();

            return;
        }

        $this->saveQuietly();
        $this->recordQualificationEvent($effectiveFrom);
    }

    /**
     * @param  list<array{qualification_status: string, effective_from: Carbon}>  $history
     */
    public function replaceQualificationHistory(array $history, User $actor): void
    {
        $this->authorizeBusinessUnitAccess($this, $actor, 'この取引先の適格判定状態を変更する権限がありません。');

        if ($history === []) {
            throw new InvalidArgumentException('適格判定履歴は1件以上必要です。');
        }

        foreach ($history as $item) {
            if (! in_array($item['qualification_status'], self::MUTABLE_QUALIFICATION_STATUSES, true)) {
                throw new InvalidArgumentException('適格判定履歴には適格または非適格のみ指定できます。');
            }
        }

        usort($history, fn (array $left, array $right): int => $left['effective_from']->getTimestamp() <=> $right['effective_from']->getTimestamp());

        DB::transaction(function () use ($history): void {
            $this->forceFill([
                'qualification_status' => $history[array_key_last($history)]['qualification_status'],
            ])->saveQuietly();

            $this->qualificationEvents()
                ->where('qualification_status', '!=', self::QUALIFICATION_STATUS_UNKNOWN)
                ->delete();

            $recordedAt = now();

            foreach ($history as $item) {
                $this->qualificationEvents()->create([
                    'qualification_status' => $item['qualification_status'],
                    'effective_from' => $item['effective_from'],
                    'recorded_at' => $recordedAt,
                ]);
            }
        });
    }

    /**
     * インボイス登録番号を正規化する。空白除去・大文字化のうえ、`T\d{13}` に正規化する。
     * 空入力は null、フォーマット不正は null を返す（呼び出し側で区別する）。
     */
    public static function normalizeRegistrationNumber(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $halfWidth = mb_convert_kana($value, 'as', 'UTF-8');
        $normalized = strtoupper((string) preg_replace('/\s+/', '', trim($halfWidth)));

        if ($normalized === '') {
            return null;
        }

        if (preg_match('/^T\d{13}$/', $normalized) === 1) {
            return $normalized;
        }

        if (preg_match('/^\d{13}$/', $normalized) === 1) {
            return 'T'.$normalized;
        }

        return null;
    }

    public function qualificationStatusAt(Carbon $date): string
    {
        $firstKnownEvent = $this->qualificationEvents()
            ->where('qualification_status', '!=', self::QUALIFICATION_STATUS_UNKNOWN)
            ->orderBy('effective_from')
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->first();

        if ($firstKnownEvent === null) {
            return self::QUALIFICATION_STATUS_UNKNOWN;
        }

        $event = $this->qualificationEvents()
            ->where('qualification_status', '!=', self::QUALIFICATION_STATUS_UNKNOWN)
            ->where('effective_from', '<=', $date)
            ->orderByDesc('effective_from')
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();

        return $event?->qualification_status ?? $firstKnownEvent->qualification_status;
    }

    protected function recordQualificationEvent(?Carbon $effectiveFrom = null): void
    {
        $now = now();

        $this->qualificationEvents()->create([
            'qualification_status' => $this->qualification_status,
            'effective_from' => $effectiveFrom ?? $now,
            'recorded_at' => $now,
        ]);
    }
}
