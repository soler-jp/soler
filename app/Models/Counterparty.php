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
