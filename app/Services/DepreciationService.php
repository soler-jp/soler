<?php

namespace App\Services;

use App\Auditing\AuditChanges;
use App\Auditing\AuditContext;
use App\Auditing\AuditEvent;
use App\Auditing\AuditTarget;
use App\Auditing\AuditTargetRole;
use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Concerns\SkipActorGuard;
use App\Models\DepreciationEntry;
use App\Models\FiscalYear;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\SubAccount;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class DepreciationService
{
    use AuthorizesBusinessUnitAccess;

    public function __construct(
        private readonly TransactionRegistrar $transactionRegistrar,
        private readonly TransactionRevisor $transactionRevisor,
    ) {}

    private const NEW_STANDARD_CAR_PRESET = [
        'asset_category' => FixedAsset::ASSET_CATEGORY_NEW_STANDARD_CAR,
        'useful_life' => 72,
        'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
    ];

    private const NEW_LIGHT_CAR_PRESET = [
        'asset_category' => FixedAsset::ASSET_CATEGORY_NEW_LIGHT_CAR,
        'useful_life' => 48,
        'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
    ];

    private const USED_STANDARD_CAR_PRESET = [
        'asset_category' => FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR,
        'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
    ];

    private const USED_LIGHT_CAR_PRESET = [
        'asset_category' => FixedAsset::ASSET_CATEGORY_USED_LIGHT_CAR,
        'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
    ];

    private const STANDARD_CAR_STATUTORY_USEFUL_LIFE_MONTHS = 72;

    private const LIGHT_CAR_STATUTORY_USEFUL_LIFE_MONTHS = 48;

    private const MINIMUM_USED_ASSET_USEFUL_LIFE_MONTHS = 24;

    #[SkipActorGuard('registerFixedAsset へ委譲するラッパー。actor 認可はそちらで行う。')]
    public function registerNewStandardCar(
        FiscalYear $fiscalYear,
        SubAccount $paymentSubAccount,
        array $fixedAssetData,
        array $transactionData,
        bool $allowRegistration = false,
        ?User $actor = null,
    ): FixedAsset {
        $assetSubAccount = $this->resolveVehicleAssetSubAccount($fiscalYear);

        return $this->registerFixedAsset(
            $fiscalYear,
            $assetSubAccount,
            $paymentSubAccount,
            array_merge($fixedAssetData, self::NEW_STANDARD_CAR_PRESET),
            $transactionData,
            $allowRegistration,
            $actor,
        );
    }

    #[SkipActorGuard('registerFixedAsset へ委譲するラッパー。actor 認可はそちらで行う。')]
    public function registerNewLightCar(
        FiscalYear $fiscalYear,
        SubAccount $paymentSubAccount,
        array $fixedAssetData,
        array $transactionData,
        bool $allowRegistration = false,
        ?User $actor = null,
    ): FixedAsset {
        $assetSubAccount = $this->resolveVehicleAssetSubAccount($fiscalYear);

        return $this->registerFixedAsset(
            $fiscalYear,
            $assetSubAccount,
            $paymentSubAccount,
            array_merge($fixedAssetData, self::NEW_LIGHT_CAR_PRESET),
            $transactionData,
            $allowRegistration,
            $actor,
        );
    }

    #[SkipActorGuard('registerFixedAsset へ委譲するラッパー。actor 認可はそちらで行う。')]
    public function registerUsedStandardCar(
        FiscalYear $fiscalYear,
        SubAccount $paymentSubAccount,
        array $fixedAssetData,
        array $transactionData,
        bool $allowRegistration = false,
        ?User $actor = null,
    ): FixedAsset {
        $assetSubAccount = $this->resolveVehicleAssetSubAccount($fiscalYear);

        return $this->registerFixedAsset(
            $fiscalYear,
            $assetSubAccount,
            $paymentSubAccount,
            array_merge(
                $fixedAssetData,
                self::USED_STANDARD_CAR_PRESET,
                [
                    'useful_life' => $this->calculateUsedVehicleUsefulLife(
                        $fixedAssetData,
                        self::STANDARD_CAR_STATUTORY_USEFUL_LIFE_MONTHS,
                    ),
                ],
            ),
            $transactionData,
            $allowRegistration,
            $actor,
        );
    }

    #[SkipActorGuard('registerFixedAsset へ委譲するラッパー。actor 認可はそちらで行う。')]
    public function registerUsedLightCar(
        FiscalYear $fiscalYear,
        SubAccount $paymentSubAccount,
        array $fixedAssetData,
        array $transactionData,
        bool $allowRegistration = false,
        ?User $actor = null,
    ): FixedAsset {
        $assetSubAccount = $this->resolveVehicleAssetSubAccount($fiscalYear);

        return $this->registerFixedAsset(
            $fiscalYear,
            $assetSubAccount,
            $paymentSubAccount,
            array_merge(
                $fixedAssetData,
                self::USED_LIGHT_CAR_PRESET,
                [
                    'useful_life' => $this->calculateUsedVehicleUsefulLife(
                        $fixedAssetData,
                        self::LIGHT_CAR_STATUTORY_USEFUL_LIFE_MONTHS,
                    ),
                ],
            ),
            $transactionData,
            $allowRegistration,
            $actor,
        );
    }

    public function updateNewStandardCar(
        FixedAsset $asset,
        array $fixedAssetData,
        ?SubAccount $paymentSubAccount,
        ?array $transactionData,
        ?User $actor,
    ): FixedAsset {
        return $this->updateFixedAsset(
            $asset,
            array_merge($fixedAssetData, self::NEW_STANDARD_CAR_PRESET),
            $paymentSubAccount,
            $transactionData,
            $actor,
        );
    }

    public function updateNewLightCar(
        FixedAsset $asset,
        array $fixedAssetData,
        ?SubAccount $paymentSubAccount,
        ?array $transactionData,
        ?User $actor,
    ): FixedAsset {
        return $this->updateFixedAsset(
            $asset,
            array_merge($fixedAssetData, self::NEW_LIGHT_CAR_PRESET),
            $paymentSubAccount,
            $transactionData,
            $actor,
        );
    }

    public function updateUsedStandardCar(
        FixedAsset $asset,
        array $fixedAssetData,
        ?SubAccount $paymentSubAccount,
        ?array $transactionData,
        ?User $actor,
    ): FixedAsset {
        return $this->updateFixedAsset(
            $asset,
            array_merge(
                $fixedAssetData,
                self::USED_STANDARD_CAR_PRESET,
                [
                    'useful_life' => $this->calculateUsedVehicleUsefulLife(
                        $fixedAssetData,
                        self::STANDARD_CAR_STATUTORY_USEFUL_LIFE_MONTHS,
                    ),
                ],
            ),
            $paymentSubAccount,
            $transactionData,
            $actor,
        );
    }

    public function updateUsedLightCar(
        FixedAsset $asset,
        array $fixedAssetData,
        ?SubAccount $paymentSubAccount,
        ?array $transactionData,
        ?User $actor,
    ): FixedAsset {
        return $this->updateFixedAsset(
            $asset,
            array_merge(
                $fixedAssetData,
                self::USED_LIGHT_CAR_PRESET,
                [
                    'useful_life' => $this->calculateUsedVehicleUsefulLife(
                        $fixedAssetData,
                        self::LIGHT_CAR_STATUTORY_USEFUL_LIFE_MONTHS,
                    ),
                ],
            ),
            $paymentSubAccount,
            $transactionData,
            $actor,
        );
    }

    /**
     * 固定資産のフィールドを編集し、
     * - active な取得仕訳があれば TransactionRevisor で revise
     * - DepreciationEntry を再生成
     * を行う。編集ガードは hasNoActiveDepreciationTransactions() && !hasManualAdjustments()。
     * 期首振替・記帳済み減価償却仕訳・手動調整のいずれかがあれば例外。
     */
    public function updateFixedAsset(
        FixedAsset $asset,
        array $fixedAssetData,
        ?SubAccount $paymentSubAccount,
        ?array $transactionData,
        ?User $actor,
    ): FixedAsset {
        $this->authorizeBusinessUnitAccess($asset, $actor);
        $fixedAssetData = $this->normalizeFixedAssetData($fixedAssetData);

        if (! $asset->hasNoActiveDepreciationTransactions() || $asset->hasManualAdjustments()) {
            throw new InvalidArgumentException('この固定資産は期首振替・減価償却仕訳または手動調整が紐付いているため編集できません。');
        }

        return DB::transaction(function () use ($asset, $fixedAssetData, $paymentSubAccount, $transactionData, $actor) {
            return AuditContext::within(AuditEvent::FixedAssetUpdated, function () use ($asset, $fixedAssetData, $paymentSubAccount, $transactionData, $actor) {
                // update() で attributes が上書きされる前にスナップショットを取る。
                // clone は attributes を配列コピーするため、以降 $asset を書き換えても
                // $before は pre-update の値を保持する。
                $before = clone $asset;

                $activeAcquisition = $asset->activeAcquisitionTransaction();

                $asset->depreciationEntries()->delete();

                $asset->update([
                    'name' => $fixedAssetData['name'],
                    'asset_category' => $fixedAssetData['asset_category'] ?? $asset->asset_category,
                    'acquisition_date' => $fixedAssetData['acquisition_date'],
                    'first_registration_date' => $fixedAssetData['first_registration_date'] ?? null,
                    'taxable_amount' => $fixedAssetData['taxable_amount'],
                    'tax_amount' => $fixedAssetData['tax_amount'] ?? 0,
                    'useful_life' => $fixedAssetData['useful_life'],
                    'depreciation_method' => $fixedAssetData['depreciation_method'] ?? $asset->depreciation_method,
                ]);

                $asset->refresh();

                if ($activeAcquisition !== null) {
                    if ($paymentSubAccount === null) {
                        throw new InvalidArgumentException('取得仕訳の相手勘定 (支払元) が指定されていません。');
                    }

                    $this->reviseAcquisitionTransaction(
                        $asset,
                        $activeAcquisition,
                        $paymentSubAccount,
                        $transactionData ?? [],
                        $actor,
                    );
                }

                $upToFiscalYear = $asset->businessUnit->currentFiscalYear;
                if ($upToFiscalYear !== null) {
                    $this->createDepreciationEntriesUpTo(
                        $upToFiscalYear,
                        $asset,
                        $asset->acquisition_date->toDateString(),
                        $fixedAssetData,
                    );
                }

                $targets = [new AuditTarget(AuditTargetRole::Subject, $asset)];
                // 取得仕訳が revise された場合は新しい active な仕訳を Affected に載せる。
                // reviseAcquisitionTransaction 側でも TransactionRevised が別途記録されるが、
                // FixedAsset 起点でも辿れるようにここでも付与する。
                // 直前の revise で $asset->acquisitionTransaction のキャッシュが
                // 古い is_active=true を持ったままなので、リレーションを reload してから
                // revision chain を辿らないと deactivated な旧 tx が返ってしまう。
                if ($activeAcquisition !== null) {
                    $asset->unsetRelation('acquisitionTransaction');
                    $newAcquisition = $asset->activeAcquisitionTransaction();
                    if ($newAcquisition !== null) {
                        $targets[] = new AuditTarget(AuditTargetRole::Affected, $newAcquisition);
                    }
                }

                app(AuditLogger::class)->record(
                    event: AuditEvent::FixedAssetUpdated,
                    targets: $targets,
                    actor: $actor,
                    changes: AuditChanges::forFixedAssetUpdated($before, $asset),
                );

                return $asset;
            });
        });
    }

    private function reviseAcquisitionTransaction(
        FixedAsset $asset,
        Transaction $activeAcquisition,
        SubAccount $paymentSubAccount,
        array $transactionData,
        ?User $actor,
    ): void {
        $debitEntry = $activeAcquisition->journalEntries->firstWhere('type', 'debit');
        $assetSubAccountId = $debitEntry?->sub_account_id;

        if ($assetSubAccountId === null) {
            throw new InvalidArgumentException('取得仕訳の借方が見つかりません。');
        }

        $overrides = [
            'transaction' => [
                'date' => $transactionData['date'] ?? $activeAcquisition->date->toDateString(),
                'description' => $transactionData['description'] ?? $activeAcquisition->description,
                'revision_reason' => __('fixed_assets.messages.acquisition_revised_reason'),
            ],
            'journal_entries' => [
                [
                    'sub_account_id' => $assetSubAccountId,
                    'type' => 'debit',
                    'net_amount' => (int) $asset->acquisition_cost,
                ],
                [
                    'sub_account_id' => $paymentSubAccount->id,
                    'type' => 'credit',
                    'net_amount' => (int) $asset->acquisition_cost,
                ],
            ],
        ];

        $this->transactionRevisor->revise(
            $activeAcquisition,
            $actor,
            $overrides,
            bypassServiceLock: true,
        );
    }

    public function registerFixedAsset(
        FiscalYear $fiscalYear,
        SubAccount $assetSubAccount,
        SubAccount $paymentSubAccount,
        array $fixedAssetData,
        array $transactionData,
        bool $allowRegistration = false,
        ?User $actor = null,
    ): FixedAsset {
        $this->authorizeBusinessUnitAccess($fiscalYear, $actor, 'この会計年度に固定資産を登録する権限がありません。');
        $fixedAssetData = $this->normalizeFixedAssetData($fixedAssetData);

        $acquisitionDate = $fixedAssetData['acquisition_date'];

        if (
            ! $allowRegistration
            && Carbon::parse($acquisitionDate)->lt(Carbon::parse($fiscalYear->start_date))
        ) {
            throw new InvalidArgumentException('過去に取得した固定資産は allowRegistration を true にしないと登録できません。');
        }

        return DB::transaction(function () use (
            $fiscalYear,
            $assetSubAccount,
            $paymentSubAccount,
            $fixedAssetData,
            $transactionData,
            $actor,
        ) {
            return AuditContext::within(AuditEvent::FixedAssetCreated, function () use (
                $fiscalYear,
                $assetSubAccount,
                $paymentSubAccount,
                $fixedAssetData,
                $transactionData,
                $actor,
            ) {
                $acquisitionDate = $fixedAssetData['acquisition_date'];
                $businessUnit = $fiscalYear->businessUnit;

                // 2. 金額計算
                $taxableAmount = $fixedAssetData['taxable_amount'];
                $taxAmount = $fixedAssetData['tax_amount'] ?? 0;

                // 3. 固定資産登録
                $asset = FixedAsset::create([
                    'business_unit_id' => $businessUnit->id,
                    'account_id' => $assetSubAccount->account_id,
                    'name' => $fixedAssetData['name'],
                    'asset_category' => $fixedAssetData['asset_category'],
                    'acquisition_date' => $acquisitionDate,
                    'first_registration_date' => $fixedAssetData['first_registration_date'] ?? null,
                    'taxable_amount' => $taxableAmount,
                    'tax_amount' => $taxAmount,
                    'useful_life' => $fixedAssetData['useful_life'],
                    'depreciation_method' => $fixedAssetData['depreciation_method'],
                ]);

                $acquisitionTransaction = null;

                // 4. 取得仕訳の登録（取得日が今年度内の場合のみ）
                if (
                    Carbon::parse($acquisitionDate)->betweenIncluded(
                        $fiscalYear->start_date,
                        $fiscalYear->end_date
                    )
                ) {
                    $acquisitionTransaction = Transaction::create([
                        'fiscal_year_id' => $fiscalYear->id,
                        'date' => $transactionData['date'],
                        'description' => $transactionData['description'],
                    ]);

                    $acquisitionTransaction->journalEntries()->createMany([
                        [
                            'sub_account_id' => $assetSubAccount->id,
                            'type' => 'debit',
                            'net_amount' => $asset->acquisition_cost,
                        ],
                        [
                            'sub_account_id' => $paymentSubAccount->id,
                            'type' => 'credit',
                            'net_amount' => $asset->acquisition_cost,
                        ],
                    ]);

                    $asset->forceFill(['acquisition_transaction_id' => $acquisitionTransaction->id])->save();
                }

                $this->createDepreciationEntriesUpTo($fiscalYear, $asset, $acquisitionDate, $fixedAssetData);

                $targets = [new AuditTarget(AuditTargetRole::Subject, $asset)];
                if ($acquisitionTransaction !== null) {
                    $targets[] = new AuditTarget(AuditTargetRole::Affected, $acquisitionTransaction);
                }

                app(AuditLogger::class)->record(
                    event: AuditEvent::FixedAssetCreated,
                    targets: $targets,
                    actor: $actor,
                    changes: AuditChanges::forFixedAssetCreated($asset),
                );

                return $asset;
            });
        });
    }

    /**
     * @param  array<string, mixed>  $fixedAssetData
     * @return array<string, mixed>
     */
    private function normalizeFixedAssetData(array $fixedAssetData): array
    {
        if (array_key_exists('gross_amount', $fixedAssetData)) {
            if (! array_key_exists('tax_type', $fixedAssetData) || ! is_string($fixedAssetData['tax_type']) || $fixedAssetData['tax_type'] === '') {
                throw ValidationException::withMessages([
                    'tax_type' => ['消費税区分を指定してください。'],
                ]);
            }

            ['taxable_amount' => $taxableAmount, 'tax_amount' => $taxAmount] = $this->splitGrossAmount(
                (int) $fixedAssetData['gross_amount'],
                $fixedAssetData['tax_type'],
            );

            $fixedAssetData['taxable_amount'] = $taxableAmount;
            $fixedAssetData['tax_amount'] = $taxAmount;
        }

        if (! array_key_exists('taxable_amount', $fixedAssetData)) {
            throw ValidationException::withMessages([
                'gross_amount' => ['税込価格を指定してください。'],
            ]);
        }

        $fixedAssetData['taxable_amount'] = (int) $fixedAssetData['taxable_amount'];
        $fixedAssetData['tax_amount'] = (int) ($fixedAssetData['tax_amount'] ?? 0);

        return $fixedAssetData;
    }

    /**
     * @return array{taxable_amount: int, tax_amount: int}
     */
    private function splitGrossAmount(int $grossAmount, string $taxType): array
    {
        $rate = match ($taxType) {
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10 => 10,
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8 => 8,
            JournalEntry::TAX_TYPE_EXEMPT,
            JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            JournalEntry::TAX_TYPE_ZERO_RATED => 0,
            default => throw ValidationException::withMessages([
                'tax_type' => ['固定資産登録では使用できない消費税区分です。'],
            ]),
        };

        if ($rate === 0) {
            return [
                'taxable_amount' => $grossAmount,
                'tax_amount' => 0,
            ];
        }

        $taxableAmount = intdiv($grossAmount * 100, 100 + $rate);

        return [
            'taxable_amount' => $taxableAmount,
            'tax_amount' => $grossAmount - $taxableAmount,
        ];
    }

    /**
     * 取得年度から $upToFiscalYear までの全年度分の DepreciationEntry を作成する。
     * 過去の年度を遡って登録する場合に、途中年度が DB に存在しないことがあるため、
     * 存在する年度分のみ作成する。
     */
    private function createDepreciationEntriesUpTo(
        FiscalYear $upToFiscalYear,
        FixedAsset $asset,
        string $acquisitionDate,
        array $fixedAssetData
    ): void {
        $businessUsageRatio = (float) ($fixedAssetData['business_usage_ratio'] ?? 1.00);

        $fullSchedule = $this->calculateDepreciationScheduleUntilFullyDepreciated($asset);
        $acquisitionYear = (int) Carbon::parse($acquisitionDate)->format('Y');

        foreach ($fullSchedule as $year => $values) {
            if ($year > $upToFiscalYear->year) {
                break;
            }

            if ($year < $acquisitionYear) {
                continue;
            }

            $fiscalYear = $upToFiscalYear->businessUnit->fiscalYears()
                ->where('year', $year)
                ->first();

            if ($fiscalYear === null) {
                continue;
            }

            $entry = DepreciationEntry::query()->firstOrNew([
                'fiscal_year_id' => $fiscalYear->id,
                'fixed_asset_id' => $asset->id,
            ]);

            if ($entry->exists && $entry->isFactual()) {
                continue;
            }

            $entry->fill($values + [
                'business_usage_ratio' => $businessUsageRatio,
                'deductible_amount' => (int) floor($values['total_amount'] * $businessUsageRatio),
                'is_manually_adjusted' => false,
                'transaction_id' => null,
            ])->save();
        }
    }

    /**
     * 取得年度から耐用年数を使い切るまでの減価償却予定を年別に返す。
     *
     * @return array<int, array{months: int, opening_balance: int, ordinary_amount: int, special_amount: int, total_amount: int, ending_balance: int}>
     */
    #[SkipActorGuard('read-only な減価償却スケジュール計算。呼び出し側で FixedAsset を actor でガードする前提。')]
    public function calculateDepreciationScheduleUntilFullyDepreciated(
        FixedAsset $asset,
        bool $ignoreFactual = false,
    ): array {
        $acquisitionDate = $asset->acquisition_date?->toDateString();

        if ($acquisitionDate === null) {
            return [];
        }

        $acquisitionYear = (int) Carbon::parse($acquisitionDate)->format('Y');
        $openingBalance = (int) $asset->acquisition_cost;
        $remainingMonths = max(0, (int) $asset->useful_life);
        $depreciationRate = $this->calculateDepreciationRate($asset);
        $annualAmount = $depreciationRate === null
            ? 0
            : (int) round(((int) $asset->acquisition_cost) * $depreciationRate, 0, PHP_ROUND_HALF_UP);

        $factualEntries = $ignoreFactual
            ? collect()
            : $asset->depreciationEntries()
                ->with('fiscalYear:id,year')
                ->get()
                ->keyBy(fn (DepreciationEntry $entry): int => (int) $entry->fiscalYear->year);

        $schedule = [];

        for ($year = $acquisitionYear; $remainingMonths > 0 && $openingBalance > 0; $year++) {
            $months = $this->calculateDepreciationMonthsForCalendarYear(
                $year,
                $acquisitionDate,
                $remainingMonths,
            );

            if ($months === 0) {
                continue;
            }

            $factualEntry = $factualEntries->get($year);

            if (
                $factualEntry instanceof DepreciationEntry
                && $factualEntry->isFactual()
                && $factualEntry->opening_balance_override !== null
            ) {
                $openingBalance = (int) $factualEntry->opening_balance_override;
            }

            if ($factualEntry instanceof DepreciationEntry && $factualEntry->isFactual()) {
                $ordinaryAmount = (int) $factualEntry->ordinary_amount;
                $specialAmount = (int) $factualEntry->special_amount;
                $totalAmount = (int) $factualEntry->total_amount;
            } else {
                $ordinaryAmount = (int) round($annualAmount * ($months / 12), 0, PHP_ROUND_HALF_UP);

                if ($ordinaryAmount > $openingBalance) {
                    $ordinaryAmount = $openingBalance;
                }

                $specialAmount = 0;
                $totalAmount = $ordinaryAmount;
            }

            $endingBalance = max(0, $openingBalance - $totalAmount);
            $remainingMonths -= $months;

            $schedule[$year] = [
                'months' => $months,
                'opening_balance' => $openingBalance,
                'ordinary_amount' => $ordinaryAmount,
                'special_amount' => $specialAmount,
                'total_amount' => $totalAmount,
                'ending_balance' => $endingBalance,
            ];

            $openingBalance = $endingBalance;
        }

        return $schedule;
    }

    #[SkipActorGuard('read-only な判定。')]
    public function isFullyDepreciated(FixedAsset $asset, FiscalYear $fiscalYear): bool
    {
        return ! array_key_exists($fiscalYear->year, $this->calculateDepreciationScheduleUntilFullyDepreciated($asset));
    }

    #[SkipActorGuard('read-only な判定。')]
    public function isStillDepreciating(FixedAsset $asset, FiscalYear $fiscalYear): bool
    {
        return ! $this->isFullyDepreciated($asset, $fiscalYear);
    }

    #[SkipActorGuard('read-only な残高計算。')]
    public function calculateEndingUndepreciatedBalance(FixedAsset $asset, FiscalYear $fiscalYear): int
    {
        $schedule = $this->calculateDepreciationScheduleUntilFullyDepreciated($asset);

        return (int) ($schedule[$fiscalYear->year]['ending_balance'] ?? 0);
    }

    private function calculateDepreciationRate(FixedAsset $asset): ?float
    {
        $usefulLife = (int) $asset->useful_life;

        if ($usefulLife <= 0) {
            return null;
        }

        return ceil((12 / $usefulLife) * 1000) / 1000;
    }

    private function calculateUsedVehicleUsefulLife(array $fixedAssetData, int $statutoryUsefulLifeMonths): int
    {
        $firstRegistrationDate = $fixedAssetData['first_registration_date'] ?? null;

        if ($firstRegistrationDate === null) {
            throw new InvalidArgumentException('中古車の登録には first_registration_date が必要です。');
        }

        $acquisitionDate = Carbon::parse($fixedAssetData['acquisition_date']);
        $firstRegistrationDate = Carbon::parse($firstRegistrationDate);

        if ($firstRegistrationDate->gt($acquisitionDate)) {
            throw new InvalidArgumentException('中古車の first_registration_date は acquisition_date 以前の日付を指定してください。');
        }

        $elapsedMonths = $this->countElapsedMonths($firstRegistrationDate, $acquisitionDate);

        if ($elapsedMonths >= $statutoryUsefulLifeMonths) {
            return max(
                self::MINIMUM_USED_ASSET_USEFUL_LIFE_MONTHS,
                (int) floor(($statutoryUsefulLifeMonths * 0.2) / 12) * 12,
            );
        }

        $usefulLifeYears = (int) floor(
            ($statutoryUsefulLifeMonths - $elapsedMonths + ($elapsedMonths * 0.2)) / 12,
        );

        return max(
            self::MINIMUM_USED_ASSET_USEFUL_LIFE_MONTHS,
            $usefulLifeYears * 12,
        );
    }

    private function countElapsedMonths(Carbon $start, Carbon $end): int
    {
        $months = ($end->year - $start->year) * 12 + ($end->month - $start->month);

        if ($end->day < $start->day) {
            $months--;
        }

        return max(0, $months);
    }

    private function resolveVehicleAssetSubAccount(FiscalYear $fiscalYear): SubAccount
    {
        $subAccount = $fiscalYear->businessUnit->getSubAccountByName('車両運搬具', '車両運搬具');

        if ($subAccount === null) {
            throw new \RuntimeException('車両運搬具の補助科目が見つかりません。');
        }

        return $subAccount;
    }

    private function calculateDepreciationMonthsForFiscalYear(FiscalYear $fiscalYear, string $acquisitionDate): int
    {
        $fiscalStart = Carbon::parse($fiscalYear->start_date)->startOfMonth();
        $fiscalEnd = Carbon::parse($fiscalYear->end_date)->endOfMonth();
        $acquisitionMonth = Carbon::parse($acquisitionDate)->startOfMonth();

        $depreciationStart = $acquisitionMonth->greaterThan($fiscalStart)
            ? $acquisitionMonth
            : $fiscalStart;

        if ($depreciationStart->greaterThan($fiscalEnd)) {
            return 0;
        }

        return $this->countMonthsIncluded($depreciationStart, $fiscalEnd);
    }

    private function calculateDepreciationMonthsForCalendarYear(
        int $year,
        string $acquisitionDate,
        int $remainingMonths
    ): int {
        $fiscalStart = Carbon::create($year, 1, 1)->startOfMonth();
        $fiscalEnd = Carbon::create($year, 12, 31)->endOfMonth();
        $acquisitionMonth = Carbon::parse($acquisitionDate)->startOfMonth();

        $depreciationStart = $acquisitionMonth->greaterThan($fiscalStart)
            ? $acquisitionMonth
            : $fiscalStart;

        if ($depreciationStart->greaterThan($fiscalEnd)) {
            return 0;
        }

        return min($this->countMonthsIncluded($depreciationStart, $fiscalEnd), $remainingMonths);
    }

    /**
     * 開始月から終了月までの月数を両端を含めて数える。
     * Carbon の diffInMonths() は float を返し、端数の暗黙の int 変換で
     * 精度が落ちるため、年・月の整数演算のみで算出する。
     */
    private function countMonthsIncluded(Carbon $start, Carbon $end): int
    {
        return ($end->year - $start->year) * 12 + ($end->month - $start->month) + 1;
    }

    public function prepareEntriesFor(FiscalYear $fiscalYear, ?User $actor): void
    {
        $this->authorizeBusinessUnitAccess($fiscalYear, $actor, 'この会計年度の減価償却明細を準備する権限がありません。');

        $businessUnit = $fiscalYear->businessUnit;

        $fixedAssets = $businessUnit->fixedAssets()
            ->with(['depreciationEntries' => function ($query): void {
                $query->orderBy('fiscal_year_id');
            }])
            ->orderBy('acquisition_date')
            ->orderBy('id')
            ->get();

        // rollover 由来の期首仕訳が存在する場合、prior year entry を持つ資産に
        // 対しては新規 entry の opening_transaction_id をこの仕訳で埋める。
        $openingTransactionId = $this->resolveActiveOpeningTransactionId($fiscalYear);

        foreach ($fixedAssets as $fixedAsset) {
            $schedule = $this->calculateDepreciationScheduleUntilFullyDepreciated($fixedAsset);
            $values = $schedule[$fiscalYear->year] ?? null;

            if ($values === null) {
                continue;
            }

            $businessUsageRatio = $this->resolveBusinessUsageRatio($fixedAsset);

            $entry = $fixedAsset->depreciationEntries()->firstOrNew([
                'fiscal_year_id' => $fiscalYear->id,
            ]);

            if ($entry->exists && $entry->isFactual()) {
                continue;
            }

            $fill = $values + [
                'business_usage_ratio' => $businessUsageRatio,
                'deductible_amount' => (int) floor($values['total_amount'] * $businessUsageRatio),
                'is_manually_adjusted' => false,
                'transaction_id' => null,
            ];

            if (
                ! $entry->exists
                && $openingTransactionId !== null
                && $this->assetWasOnBooksBefore($fixedAsset, $fiscalYear)
            ) {
                $fill['opening_transaction_id'] = $openingTransactionId;
            }

            $entry->fill($fill)->save();
        }
    }

    private function resolveActiveOpeningTransactionId(FiscalYear $fiscalYear): ?int
    {
        // 固定資産の期首簿価は fixed_asset 期首仕訳に集約する。DepreciationEntry
        // が general 期首仕訳を指してしまうと、期首金額 override 時の sync が
        // 効かなくなる (syncFixedAssetOpeningTransactionFor が fixed_asset タイプに絞るため)。
        return $fiscalYear->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->value('id');
    }

    /**
     * この資産が $fiscalYear の期首時点で既に帳簿に載っていたかを判定する。
     * 前年度以前の DepreciationEntry が存在すれば、取得仕訳 (当年取得) 経由でも
     * 期首振替 (過年度取得) 経由でも、帳簿には既に載っている。
     */
    private function assetWasOnBooksBefore(FixedAsset $asset, FiscalYear $fiscalYear): bool
    {
        return $asset->depreciationEntries()
            ->whereHas('fiscalYear', fn ($q) => $q->where('year', '<', $fiscalYear->year))
            ->exists();
    }

    /**
     * 過年度取得の固定資産に対して、$fiscalYear の期首仕訳へ
     * 借方: 資産勘定 (期首簿価) を追加する。貸方 (元入金) は total を再計算。
     *
     * 既存の active な期首仕訳 (Bank/Cash/OpeningBalance 由来) があれば行追加で revise し、
     * 無ければ新規作成する。同一 (資産, 年度) の二重登録は
     * DepreciationEntry.opening_transaction_id で拒否。
     */
    public function registerInitialOpeningTransfer(
        FixedAsset $asset,
        FiscalYear $fiscalYear,
        ?User $actor,
    ): Transaction {
        $this->authorizeBusinessUnitAccess($asset, $actor, 'この固定資産の期首振替を作成する権限がありません。');
        $this->authorizeBusinessUnitAccess($fiscalYear, $actor, 'この会計年度に期首振替を作成する権限がありません。');
        assert($actor instanceof User);

        if ($asset->business_unit_id !== $fiscalYear->business_unit_id) {
            throw new InvalidArgumentException('資産と会計年度の事業体が一致しません。');
        }

        $acquisitionDate = $asset->acquisition_date;

        if ($acquisitionDate === null) {
            throw new InvalidArgumentException('取得日が未設定の固定資産には期首振替を作成できません。');
        }

        if (! $acquisitionDate->lt(Carbon::parse($fiscalYear->start_date))) {
            throw new InvalidArgumentException('過年度取得の固定資産にのみ期首振替を作成できます。');
        }

        $openingBalance = $this->calculateOpeningBalanceFor($asset, $fiscalYear);

        if ($openingBalance <= 0) {
            throw new InvalidArgumentException('期首簿価が 0 以下のため期首振替は作成できません。');
        }

        $assetSubAccount = $this->resolveFixedAssetSubAccount($fiscalYear, $asset);

        return DB::transaction(function () use ($asset, $fiscalYear, $openingBalance, $assetSubAccount, $actor) {
            $lockedEntry = DepreciationEntry::query()
                ->where('fixed_asset_id', $asset->id)
                ->where('fiscal_year_id', $fiscalYear->id)
                ->lockForUpdate()
                ->first();

            if ($lockedEntry === null) {
                throw new InvalidArgumentException('この年度の減価償却明細が存在しません。');
            }

            if ($lockedEntry->opening_transaction_id !== null) {
                throw new InvalidArgumentException('この固定資産の期首振替は既に登録されています。');
            }

            $transaction = $this->syncOpeningEntryForFixedAsset(
                $fiscalYear,
                $assetSubAccount,
                $openingBalance,
                $asset->name,
                $actor,
            );

            $lockedEntry->forceFill([
                'opening_transaction_id' => $transaction->id,
            ])->save();

            return $transaction;
        });
    }

    /**
     * 翌期繰越用に、事前計算された資産一つずつの debit 行から fixed_asset 期首仕訳を新規登録する。
     * この年度に既に fixed_asset 期首仕訳が存在する場合は例外 (rollover は一発勝負)。
     *
     * FiscalYear::createFiscalYear が prepareEntriesFor を呼ぶタイミングでは
     * この仕訳がまだ無いので、当該年度の DepreciationEntry は opening_transaction_id
     * が null で作られている。ここで作成後に該当 entry を再走査して、まだ紐付いて
     * いないものだけ FK を埋め直す。
     *
     * @param  array<int, array{fixed_asset_id: int, account_name: string, sub_account_name: string, amount: int}>  $entries
     */
    public function registerRolloverOpeningEntry(
        FiscalYear $fiscalYear,
        array $entries,
        ?User $actor,
    ): ?Transaction {
        $this->authorizeBusinessUnitAccess($fiscalYear, $actor, 'この会計年度に固定資産の期首仕訳を作成する権限がありません。');
        assert($actor instanceof User);

        if ($entries === []) {
            return null;
        }

        return DB::transaction(function () use ($fiscalYear, $entries, $actor): ?Transaction {
            $existing = $fiscalYear->transactions()
                ->where('is_opening_entry', true)
                ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw new InvalidArgumentException('この会計年度にはすでに固定資産の期首仕訳が登録されています。');
            }

            $capitalSubAccount = $this->resolveOwnerCapitalSubAccount($fiscalYear);

            $rows = [];
            $totalDebit = 0;

            foreach ($entries as $entry) {
                $amount = (int) $entry['amount'];

                if ($amount <= 0) {
                    continue;
                }

                $accountName = (string) $entry['account_name'];
                $subAccountName = (string) ($entry['sub_account_name'] ?? $accountName);

                $subAccount = $fiscalYear->businessUnit->getSubAccountByName($accountName, $subAccountName);

                if ($subAccount === null) {
                    throw new \RuntimeException("{$accountName} の補助科目が見つかりません。");
                }

                $rows[] = [
                    'sub_account_id' => $subAccount->id,
                    'type' => JournalEntry::TYPE_DEBIT,
                    'net_amount' => $amount,
                ];
                $totalDebit += $amount;
            }

            if ($totalDebit === 0) {
                return null;
            }

            $rows[] = [
                'sub_account_id' => $capitalSubAccount->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'net_amount' => $totalDebit,
            ];

            $transaction = $this->transactionRegistrar->register(
                $fiscalYear,
                [
                    'date' => $fiscalYear->start_date->toDateString(),
                    'description' => '固定資産の期首残高設定',
                    'is_opening_entry' => true,
                    'opening_entry_type' => Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET,
                ],
                $rows,
                $actor,
            );

            $fixedAssetIds = array_values(array_unique(array_map(
                static fn (array $entry): int => (int) $entry['fixed_asset_id'],
                $entries,
            )));

            DepreciationEntry::query()
                ->where('fiscal_year_id', $fiscalYear->id)
                ->whereIn('fixed_asset_id', $fixedAssetIds)
                ->whereNull('opening_transaction_id')
                ->update(['opening_transaction_id' => $transaction->id]);

            return $transaction;
        });
    }

    /**
     * 固定資産専用の期首仕訳 (opening_entry_type='fixed_asset') に資産の debit 行を追加する。
     *
     * この Transaction は借方が固定資産 debit のみ、貸方が元入金 1 本、で構成される。
     * 一般の期首仕訳 (現金・銀行・棚卸など) とは分離されているので、他行の保持や
     * 差引計算は不要。debit 合計をそのまま元入金 credit として貼り直す。
     *
     * 既に固定資産専用の active な期首仕訳があれば TransactionRevisor で行追加、
     * 無ければ TransactionRegistrar で新規作成する。
     */
    private function syncOpeningEntryForFixedAsset(
        FiscalYear $fiscalYear,
        SubAccount $assetSubAccount,
        int $amount,
        string $assetName,
        User $actor,
    ): Transaction {
        $capitalSubAccount = $this->resolveOwnerCapitalSubAccount($fiscalYear);

        $existingOpeningEntry = $fiscalYear->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();

        if ($existingOpeningEntry === null) {
            return $this->transactionRegistrar->register(
                $fiscalYear,
                [
                    'date' => $fiscalYear->start_date->toDateString(),
                    'description' => '固定資産の期首残高設定',
                    'is_opening_entry' => true,
                    'opening_entry_type' => Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET,
                ],
                [
                    [
                        'sub_account_id' => $assetSubAccount->id,
                        'type' => JournalEntry::TYPE_DEBIT,
                        'net_amount' => $amount,
                    ],
                    [
                        'sub_account_id' => $capitalSubAccount->id,
                        'type' => JournalEntry::TYPE_CREDIT,
                        'net_amount' => $amount,
                    ],
                ],
                $actor,
            );
        }

        $existingOpeningEntry->loadMissing('journalEntries');

        // 既存の固定資産 debit 行を全て保持する。元入金 credit は最後に総額で貼り直す。
        $rows = $existingOpeningEntry->journalEntries
            ->reject(fn (JournalEntry $entry): bool => $entry->sub_account_id === $capitalSubAccount->id)
            ->map(fn (JournalEntry $entry): array => [
                'sub_account_id' => $entry->sub_account_id,
                'type' => $entry->type,
                'net_amount' => (int) $entry->net_amount,
            ])
            ->values();

        $rows->push([
            'sub_account_id' => $assetSubAccount->id,
            'type' => JournalEntry::TYPE_DEBIT,
            'net_amount' => $amount,
        ]);

        $totalDebit = (int) $rows->where('type', JournalEntry::TYPE_DEBIT)->sum('net_amount');

        $rows->push([
            'sub_account_id' => $capitalSubAccount->id,
            'type' => JournalEntry::TYPE_CREDIT,
            'net_amount' => $totalDebit,
        ]);

        return $this->transactionRevisor->revise(
            $existingOpeningEntry,
            $actor,
            [
                'transaction' => [
                    'revision_reason' => sprintf('固定資産「%s」の期首残高を追加', $assetName),
                ],
                'journal_entries' => $rows->all(),
            ],
            bypassServiceLock: true,
        );
    }

    #[SkipActorGuard('read-only な期首簿価計算。呼び出し側で FixedAsset を actor でガードする前提。')]
    public function calculateOpeningBalanceFor(FixedAsset $asset, FiscalYear $fiscalYear): int
    {
        $schedule = $this->calculateDepreciationScheduleUntilFullyDepreciated($asset);

        // 当年の schedule[year]['opening_balance'] は当年 entry の
        // opening_balance_override を反映済み。前年の ending_balance を
        // 読むと当年の override が無視されるので、当年の opening_balance
        // を直接使う。schedule に当年が無い (償却完了後) 場合のみ
        // 前年末残高にフォールバックする。
        if (array_key_exists($fiscalYear->year, $schedule)) {
            return (int) $schedule[$fiscalYear->year]['opening_balance'];
        }

        $previousYear = $fiscalYear->year - 1;

        return (int) ($schedule[$previousYear]['ending_balance'] ?? 0);
    }

    /**
     * 期末処理向けの減価償却プレビュー。償却対象の各固定資産について
     * 当年度の明細情報を返す。明細未作成の資産があれば prepareEntriesFor
     * を呼び出して補完してから返す。
     *
     * @return array<int, array{
     *     fixed_asset_id: int,
     *     entry_id: int,
     *     name: string,
     *     total_amount: int,
     *     business_usage_ratio: float,
     *     deductible_amount: int,
     *     is_posted: bool,
     *     is_manually_adjusted: bool,
     * }>
     */
    public function previewFor(FiscalYear $fiscalYear, ?User $actor): array
    {
        $this->authorizeBusinessUnitAccess($fiscalYear, $actor, 'この会計年度の減価償却プレビューを閲覧する権限がありません。');

        $this->prepareEntriesFor($fiscalYear, $actor);

        $businessUnit = $fiscalYear->businessUnit;

        return $businessUnit->depreciatingFixedAssets($fiscalYear)
            ->map(function (FixedAsset $asset) use ($fiscalYear): ?array {
                $entry = $asset->depreciationEntries()
                    ->where('fiscal_year_id', $fiscalYear->id)
                    ->first();

                if ($entry === null) {
                    return null;
                }

                return [
                    'fixed_asset_id' => (int) $asset->id,
                    'entry_id' => (int) $entry->id,
                    'name' => (string) $asset->name,
                    'total_amount' => (int) $entry->total_amount,
                    'business_usage_ratio' => (float) $entry->business_usage_ratio,
                    'deductible_amount' => (int) $entry->deductible_amount,
                    'is_posted' => ! $entry->isUnposted(),
                    'is_manually_adjusted' => (bool) $entry->is_manually_adjusted,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array{
     *     ordinary_amount?: int|string|null,
     *     special_amount?: int|string|null,
     *     business_usage_ratio?: int|float|string|null,
     *     opening_balance?: int|string|null,
     * }  $amounts
     */
    public function adjustEntry(DepreciationEntry $entry, array $amounts, ?User $actor): DepreciationEntry
    {
        $this->authorizeBusinessUnitAccess($entry, $actor, 'この減価償却明細を調整する権限がありません。');
        assert($actor instanceof User);

        return DB::transaction(function () use ($entry, $amounts, $actor): DepreciationEntry {
            $lockedEntry = DepreciationEntry::query()
                ->with(['fiscalYear', 'fixedAsset'])
                ->lockForUpdate()
                ->findOrFail($entry->getKey());

            if ($lockedEntry->fiscalYear !== null && $lockedEntry->fiscalYear->is_closed) {
                throw new InvalidArgumentException('決算済みの年度の減価償却明細は調整できません。');
            }

            $ordinaryAmount = $this->normalizeNonNegativeInt(
                $amounts['ordinary_amount'] ?? (int) $lockedEntry->ordinary_amount,
                '普通償却額は 0 以上の整数で入力してください。',
            );

            $specialAmount = $this->normalizeNonNegativeInt(
                $amounts['special_amount'] ?? (int) $lockedEntry->special_amount,
                '割増償却額は 0 以上の整数で入力してください。',
            );

            $businessUsageRatio = $this->normalizeBusinessUsageRatio(
                $amounts['business_usage_ratio'] ?? (float) $lockedEntry->business_usage_ratio,
            );

            $totalAmount = $ordinaryAmount + $specialAmount;

            $referenceOpeningBalance = $this->resolveOpeningBalanceForEntry($lockedEntry);

            $openingBalanceInput = array_key_exists('opening_balance', $amounts)
                ? $this->normalizeNonNegativeInt(
                    $amounts['opening_balance'],
                    '期首金額は 0 以上の整数で入力してください。',
                )
                : ($lockedEntry->opening_balance_override ?? $referenceOpeningBalance);

            $openingBalanceOverride = $openingBalanceInput === $referenceOpeningBalance
                ? null
                : $openingBalanceInput;

            // 当年度取得の資産は期首金額 override を許可しない。
            // reference と一致するなら実質 no-op なので通す (フォーム側が常に opening_balance を送る想定への配慮)。
            if ($openingBalanceOverride !== null) {
                $asset = $lockedEntry->fixedAsset;
                $fiscalYear = $lockedEntry->fiscalYear;

                if ($asset === null || $fiscalYear === null) {
                    throw new InvalidArgumentException('減価償却明細の関連データが不足しています。');
                }

                if ($asset->acquisition_date !== null && ! $asset->acquisition_date->lt($fiscalYear->start_date)) {
                    throw new InvalidArgumentException('当年度取得の固定資産の期首金額は上書きできません。');
                }
            }

            $previousOverride = $lockedEntry->opening_balance_override !== null
                ? (int) $lockedEntry->opening_balance_override
                : null;

            $effectiveOpeningBalance = $openingBalanceOverride ?? $referenceOpeningBalance;

            if ($totalAmount > $effectiveOpeningBalance) {
                throw new InvalidArgumentException('未償却残高がマイナスになる金額には調整できません。');
            }

            $deductibleAmount = (int) floor($totalAmount * $businessUsageRatio);

            $lockedEntry->forceFill([
                'ordinary_amount' => $ordinaryAmount,
                'special_amount' => $specialAmount,
                'total_amount' => $totalAmount,
                'business_usage_ratio' => $businessUsageRatio,
                'deductible_amount' => $deductibleAmount,
                'is_manually_adjusted' => true,
                'opening_balance_override' => $openingBalanceOverride,
            ])->save();

            if ($openingBalanceOverride !== $previousOverride) {
                $this->syncFixedAssetOpeningTransactionFor($lockedEntry->refresh(), $actor);
            }

            if ($lockedEntry->transaction_id !== null) {
                $this->syncPostedDepreciationTransactionFor($lockedEntry->refresh(), $actor);
            }

            return $lockedEntry->refresh();
        });
    }

    public function updateBusinessUsageRatio(
        DepreciationEntry $entry,
        float $businessUsageRatio,
        ?User $actor,
    ): DepreciationEntry {
        $this->authorizeBusinessUnitAccess($entry, $actor, 'この減価償却明細の事業使用割合を修正する権限がありません。');
        assert($actor instanceof User);

        return DB::transaction(function () use ($entry, $businessUsageRatio, $actor): DepreciationEntry {
            return AuditContext::within(AuditEvent::DepreciationEntryUpdated, function () use ($entry, $businessUsageRatio, $actor): DepreciationEntry {
                $lockedEntry = DepreciationEntry::query()
                    ->with(['fiscalYear', 'fixedAsset', 'transaction'])
                    ->lockForUpdate()
                    ->findOrFail($entry->getKey());

                if ($lockedEntry->fiscalYear !== null && $lockedEntry->fiscalYear->is_closed) {
                    throw new InvalidArgumentException('決算済みの年度の減価償却明細は調整できません。');
                }

                $normalizedRatio = $this->normalizeBusinessUsageRatio($businessUsageRatio);
                $deductibleAmount = (int) floor((int) $lockedEntry->total_amount * $normalizedRatio);

                $before = clone $lockedEntry;

                $lockedEntry->forceFill([
                    'business_usage_ratio' => $normalizedRatio,
                    'deductible_amount' => $deductibleAmount,
                    'is_manually_adjusted' => true,
                ])->save();

                if ($lockedEntry->transaction_id !== null) {
                    $this->syncPostedDepreciationTransactionFor($lockedEntry->refresh(), $actor);
                }

                $updatedEntry = $lockedEntry->refresh();
                $updatedEntry->loadMissing('transaction');

                $targets = [
                    new AuditTarget(AuditTargetRole::Subject, $updatedEntry),
                ];

                if ($updatedEntry->transaction !== null) {
                    $targets[] = new AuditTarget(AuditTargetRole::Affected, $updatedEntry->transaction);
                }

                app(AuditLogger::class)->record(
                    event: AuditEvent::DepreciationEntryUpdated,
                    targets: $targets,
                    actor: $actor,
                    changes: AuditChanges::forDepreciationEntryUpdated($before, $updatedEntry),
                );

                return $updatedEntry;
            });
        });
    }

    /**
     * 固定資産専用の期首仕訳を、その年度の全参加固定資産の期首金額に基づき再構築する。
     *
     * 参加固定資産 = active fixed_asset 期首仕訳の revision chain に属する tx を
     * opening_transaction_id に持つ DepreciationEntry。
     * 一般 (general) 期首仕訳の tx id を FK に持つ entry (rollover 経由で prepareEntriesFor が
     * セットしたもの) は混ぜない。
     *
     * 対象年度に active な fixed_asset 期首仕訳が無ければ何もしない
     * (FK が指す tx が deactivate 済みで active revision が無い、または元々未登録)。
     *
     * 参加資産の期首金額が全て 0 になる (全て償却完了 / 唯一の資産の override を 0 に等) 場合、
     * revise ではなく Transaction::deactivate で対応 (空の journal_entries は Validator が拒否)。
     */
    private function syncFixedAssetOpeningTransactionFor(
        DepreciationEntry $modifiedEntry,
        User $actor,
    ): void {
        $fiscalYear = $modifiedEntry->fiscalYear;

        $activeOpeningTx = $fiscalYear->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();

        if ($activeOpeningTx === null) {
            return;
        }

        $chainIds = $this->collectRevisionChainIds($activeOpeningTx);

        $capitalSubAccount = $this->resolveOwnerCapitalSubAccount($fiscalYear);

        $participatingEntries = DepreciationEntry::query()
            ->where('fiscal_year_id', $fiscalYear->id)
            ->whereIn('opening_transaction_id', $chainIds)
            ->with('fixedAsset.account')
            ->get();

        $rows = collect();
        $totalDebit = 0;

        foreach ($participatingEntries as $entry) {
            $subAccount = $this->resolveFixedAssetSubAccount($fiscalYear, $entry->fixedAsset);
            $openingBalance = (int) $this->calculateOpeningBalanceFor($entry->fixedAsset, $fiscalYear);

            if ($openingBalance <= 0) {
                continue;
            }

            $rows->push([
                'sub_account_id' => $subAccount->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'net_amount' => $openingBalance,
            ]);
            $totalDebit += $openingBalance;
        }

        if ($totalDebit === 0) {
            $activeOpeningTx->deactivate(
                $actor,
                sprintf('固定資産「%s」の期首金額調整により参加資産が全て 0 になったため', $modifiedEntry->fixedAsset->name),
            );

            return;
        }

        $rows->push([
            'sub_account_id' => $capitalSubAccount->id,
            'type' => JournalEntry::TYPE_CREDIT,
            'net_amount' => $totalDebit,
        ]);

        $this->transactionRevisor->revise(
            $activeOpeningTx,
            $actor,
            [
                'transaction' => [
                    'revision_reason' => sprintf('固定資産「%s」の期首金額調整', $modifiedEntry->fixedAsset->name),
                ],
                'journal_entries' => $rows->all(),
            ],
            bypassServiceLock: true,
        );
    }

    /**
     * $tx を起点に revised_from_transaction_id を遡り、この revision chain に
     * 属する全ての Transaction id を返す (active な $tx 自身を含む)。
     *
     * @return list<int>
     */
    private function collectRevisionChainIds(Transaction $tx): array
    {
        $ids = [(int) $tx->id];
        $cursorId = $tx->revised_from_transaction_id;

        while ($cursorId !== null) {
            $ids[] = (int) $cursorId;
            $cursorId = Transaction::query()->whereKey($cursorId)->value('revised_from_transaction_id');
        }

        return $ids;
    }

    private function normalizeNonNegativeInt(int|string|null $value, string $errorMessage): int
    {
        $normalized = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0],
        ]);

        if ($normalized === false) {
            throw new InvalidArgumentException($errorMessage);
        }

        return $normalized;
    }

    private function normalizeBusinessUsageRatio(int|float|string|null $value): float
    {
        $normalized = filter_var($value, FILTER_VALIDATE_FLOAT);

        if ($normalized === false || $normalized < 0.0 || $normalized > 1.0) {
            throw new InvalidArgumentException('事業使用割合は 0% 〜 100% で指定してください。');
        }

        return $normalized;
    }

    /**
     * 事業使用割合を上書きしてから当該減価償却明細を記帳する。
     * $businessUsageRatio は 0.0 〜 1.0 の割合。
     */
    public function postWithRatio(
        DepreciationEntry $entry,
        float $businessUsageRatio,
        User $actor,
    ): void {
        $this->authorizeBusinessUnitAccess($entry, $actor, 'この減価償却明細を記帳する権限がありません。');

        if ($businessUsageRatio < 0.0 || $businessUsageRatio > 1.0) {
            throw new InvalidArgumentException('事業使用割合は 0% 〜 100% で指定してください。');
        }

        DB::transaction(function () use ($entry, $businessUsageRatio, $actor): void {
            $lockedEntry = DepreciationEntry::query()
                ->with(['fiscalYear.businessUnit', 'fixedAsset.account'])
                ->lockForUpdate()
                ->findOrFail($entry->getKey());

            if (! $lockedEntry->isUnposted()) {
                throw new InvalidArgumentException('この減価償却明細は既に記帳済みです。');
            }

            $lockedEntry->forceFill([
                'business_usage_ratio' => $businessUsageRatio,
                'deductible_amount' => (int) floor((int) $lockedEntry->total_amount * $businessUsageRatio),
            ])->save();

            $this->registerTransactionFor($lockedEntry->refresh(), $actor);
        });
    }

    public function registerTransactionFor(DepreciationEntry $entry, User $actor): void
    {
        $this->authorizeBusinessUnitAccess($entry, $actor, 'この減価償却明細を記帳する権限がありません。');

        $entry->loadMissing('fiscalYear.businessUnit', 'fixedAsset.account');

        if (! $entry->isUnposted()) {
            throw new InvalidArgumentException('この減価償却明細は既に記帳済みです。');
        }

        $journalEntries = $this->buildDepreciationJournalRows($entry);

        if ($journalEntries === []) {
            return;
        }

        $transaction = $this->transactionRegistrar->register(
            $entry->fiscalYear,
            $this->buildDepreciationTransactionData($entry),
            $journalEntries,
            $actor,
        );

        $entry->forceFill([
            'transaction_id' => $transaction->id,
        ])->save();
    }

    /**
     * 記帳済み entry の内容が変わったときに、対応する減価償却 tx を再生成する。
     *
     * 減価償却 tx の journal rows は完全に entry から決まるので、
     * 汎用 revise (行の部分編集) ではなく「旧 tx を deactivate → 新 tx を発行 →
     * revised_from_transaction_id を張って entry の FK を新 tx に差し替え」で置換する。
     *
     * 変更後の total_amount が 0 になった場合は新 tx を発行せず、旧 tx を deactivate して
     * entry.transaction_id を null に戻す。
     */
    private function syncPostedDepreciationTransactionFor(DepreciationEntry $entry, User $actor): void
    {
        $entry->loadMissing('fiscalYear.businessUnit', 'fixedAsset.account');

        $oldTransaction = Transaction::query()
            ->lockForUpdate()
            ->findOrFail($entry->transaction_id);

        $reason = sprintf(
            '減価償却明細修正に伴う再記帳: %s',
            $entry->fixedAsset->name,
        );

        $oldTransaction->deactivate($actor, $reason);

        $journalEntries = $this->buildDepreciationJournalRows($entry);

        if ($journalEntries === []) {
            $entry->forceFill(['transaction_id' => null])->save();

            return;
        }

        $newTransaction = $this->transactionRegistrar->register(
            $entry->fiscalYear,
            $this->buildDepreciationTransactionData($entry),
            $journalEntries,
            $actor,
        );

        $newTransaction->forceFill([
            'revised_from_transaction_id' => $oldTransaction->id,
        ])->save();

        $entry->forceFill(['transaction_id' => $newTransaction->id])->save();
    }

    /**
     * @return list<array{sub_account_id: int, type: string, net_amount: int, tax_type: string, tax_amount: int}>
     */
    private function buildDepreciationJournalRows(DepreciationEntry $entry): array
    {
        $totalAmount = (int) $entry->total_amount;

        if ($totalAmount <= 0) {
            return [];
        }

        $assetSubAccount = $this->resolveFixedAssetSubAccount($entry->fiscalYear, $entry->fixedAsset);

        $deductibleAmount = (int) $entry->deductible_amount;
        $householdAmount = $totalAmount - $deductibleAmount;

        $rows = [];

        if ($deductibleAmount > 0) {
            $expenseSubAccount = $this->resolveDepreciationExpenseSubAccount($entry->fiscalYear);

            $rows[] = [
                'sub_account_id' => $expenseSubAccount->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'net_amount' => $deductibleAmount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                'tax_amount' => 0,
            ];
        }

        if ($householdAmount > 0) {
            $ownerDrawSubAccount = $this->resolveOwnerDrawSubAccount($entry->fiscalYear);

            $rows[] = [
                'sub_account_id' => $ownerDrawSubAccount->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'net_amount' => $householdAmount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                'tax_amount' => 0,
            ];
        }

        $rows[] = [
            'sub_account_id' => $assetSubAccount->id,
            'type' => JournalEntry::TYPE_CREDIT,
            'net_amount' => $totalAmount,
            'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            'tax_amount' => 0,
        ];

        return $rows;
    }

    /**
     * @return array{date: string, description: string, is_adjusting_entry: bool, adjusting_entry_type: string}
     */
    private function buildDepreciationTransactionData(DepreciationEntry $entry): array
    {
        return [
            'date' => $entry->fiscalYear->end_date->toDateString(),
            'description' => sprintf('%d年 減価償却: %s', $entry->fiscalYear->year, $entry->fixedAsset->name),
            'is_adjusting_entry' => true,
            'adjusting_entry_type' => Transaction::ADJUSTING_ENTRY_TYPE_DEPRECIATION,
        ];
    }

    private function resolveBusinessUsageRatio(FixedAsset $asset): float
    {
        $businessUsageRatio = $asset->depreciationEntries()
            ->orderBy('fiscal_year_id')
            ->value('business_usage_ratio');

        if ($businessUsageRatio === null) {
            return 1.00;
        }

        return (float) $businessUsageRatio;
    }

    private function resolveOpeningBalanceForEntry(DepreciationEntry $entry): int
    {
        $asset = $entry->fixedAsset;
        $fiscalYear = $entry->fiscalYear;

        if ($asset === null || $fiscalYear === null) {
            throw new InvalidArgumentException('減価償却明細の関連データが不足しています。');
        }

        $previousYear = $fiscalYear->year - 1;
        $schedule = $this->calculateDepreciationScheduleUntilFullyDepreciated($asset);

        if (array_key_exists($previousYear, $schedule)) {
            return (int) $schedule[$previousYear]['ending_balance'];
        }

        return $asset->acquisition_date?->year === $fiscalYear->year
            ? (int) $asset->acquisition_cost
            : 0;
    }

    private function resolveDepreciationExpenseSubAccount(FiscalYear $fiscalYear): SubAccount
    {
        $subAccount = $fiscalYear->businessUnit->getSubAccountByName('減価償却費', '減価償却費');

        if ($subAccount === null) {
            throw new \RuntimeException('減価償却費の補助科目が見つかりません。');
        }

        return $subAccount;
    }

    private function resolveOwnerDrawSubAccount(FiscalYear $fiscalYear): SubAccount
    {
        $subAccount = $fiscalYear->businessUnit->getSubAccountByName('事業主貸', '事業主貸');

        if ($subAccount === null) {
            throw new \RuntimeException('事業主貸の補助科目が見つかりません。');
        }

        return $subAccount;
    }

    private function resolveOwnerCapitalSubAccount(FiscalYear $fiscalYear): SubAccount
    {
        $subAccount = $fiscalYear->businessUnit->getSubAccountByName('元入金', '元入金');

        if ($subAccount === null) {
            throw new \RuntimeException('元入金の補助科目が見つかりません。');
        }

        return $subAccount;
    }

    private function resolveFixedAssetSubAccount(FiscalYear $fiscalYear, FixedAsset $asset): SubAccount
    {
        $accountName = $asset->account->name;
        $subAccount = $fiscalYear->businessUnit->getSubAccountByName($accountName, $accountName);

        if ($subAccount === null) {
            throw new \RuntimeException("{$accountName} の補助科目が見つかりません。");
        }

        return $subAccount;
    }
}
