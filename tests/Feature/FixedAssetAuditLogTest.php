<?php

namespace Tests\Feature;

use App\Auditing\AuditEvent;
use App\Auditing\AuditTargetRole;
use App\Models\AuditLog;
use App\Models\DepreciationEntry;
use App\Models\FixedAsset;
use App\Models\User;
use App\Services\DepreciationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FixedAssetAuditLogTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function register_fixed_assetは取得仕訳込みでfixed_asset_created監査ログを保存する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '固定資産監査テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        $asset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear,
            $paymentSubAccount,
            [
                'name' => '監査ログ検証用PRIUS',
                'acquisition_date' => '2025-04-01',
                'taxable_amount' => 3_000_000,
                'tax_amount' => 300_000,
            ],
            [
                'date' => '2025-04-01',
                'description' => '監査ログ検証用PRIUSを購入',
            ],
            actor: $user,
        );

        $this->assertSame(
            1,
            AuditLog::query()->where('event_type', AuditEvent::FixedAssetCreated->value)->count(),
        );

        $auditLog = AuditLog::query()
            ->with('targets')
            ->where('event_type', AuditEvent::FixedAssetCreated->value)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($user->id, $auditLog->actor_id);
        $this->assertSame($unit->id, $auditLog->business_unit_id);
        $this->assertSame([null, '監査ログ検証用PRIUS'], $auditLog->changes['subject']['name'] ?? null);
        $this->assertSame([null, FixedAsset::ASSET_CATEGORY_NEW_STANDARD_CAR], $auditLog->changes['subject']['asset_category'] ?? null);
        $this->assertSame([null, '2025-04-01'], $auditLog->changes['subject']['acquisition_date'] ?? null);
        $this->assertSame([null, 3_000_000], $auditLog->changes['subject']['taxable_amount'] ?? null);
        $this->assertSame([null, 300_000], $auditLog->changes['subject']['tax_amount'] ?? null);
        $this->assertSame([null, 72], $auditLog->changes['subject']['useful_life'] ?? null);
        $this->assertSame([null, FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE], $auditLog->changes['subject']['depreciation_method'] ?? null);

        $subjectTarget = $auditLog->targets->firstWhere('role', AuditTargetRole::Subject);
        $affectedTarget = $auditLog->targets->firstWhere('role', AuditTargetRole::Affected);

        $this->assertNotNull($subjectTarget);
        $this->assertSame($asset->getMorphClass(), $subjectTarget?->auditable_type);
        $this->assertSame((string) $asset->getKey(), $subjectTarget?->auditable_id);

        $this->assertNotNull($affectedTarget);
        $acquisitionTransaction = $asset->activeAcquisitionTransaction();
        $this->assertNotNull($acquisitionTransaction);
        $this->assertSame($acquisitionTransaction->getMorphClass(), $affectedTarget?->auditable_type);
        $this->assertSame((string) $acquisitionTransaction->getKey(), $affectedTarget?->auditable_id);
    }

    #[Test]
    public function 過年度取得は取得仕訳なしでfixed_asset_created監査ログを保存する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '過年度取得の監査テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        $asset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear,
            $paymentSubAccount,
            [
                'name' => '過年度取得のN-BOX',
                'acquisition_date' => '2024-10-03',
                'taxable_amount' => 2_000_000,
                'tax_amount' => 200_000,
            ],
            [
                'date' => '2024-10-03',
                'description' => '過年度取得のN-BOXを登録',
            ],
            true,
            $user,
        );

        $this->assertNull($asset->activeAcquisitionTransaction());

        $auditLog = AuditLog::query()
            ->with('targets')
            ->where('event_type', AuditEvent::FixedAssetCreated->value)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(1, $auditLog->targets->count());
        $subjectTarget = $auditLog->targets->firstWhere('role', AuditTargetRole::Subject);
        $this->assertNotNull($subjectTarget);
        $this->assertSame($asset->getMorphClass(), $subjectTarget?->auditable_type);
        $this->assertSame((string) $asset->getKey(), $subjectTarget?->auditable_id);
    }

    #[Test]
    public function update_fixed_assetは変更フィールドのみをfixed_asset_updated監査ログに載せる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '固定資産修正監査テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        $asset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear,
            $paymentSubAccount,
            [
                'name' => '修正前PRIUS',
                'acquisition_date' => '2025-04-01',
                'taxable_amount' => 3_000_000,
                'tax_amount' => 300_000,
            ],
            [
                'date' => '2025-04-01',
                'description' => '修正前PRIUSを購入',
            ],
            actor: $user,
        );

        $originalActiveAcquisitionId = $asset->activeAcquisitionTransaction()?->getKey();
        $this->assertNotNull($originalActiveAcquisitionId);

        $createdCountBefore = AuditLog::query()
            ->where('event_type', AuditEvent::FixedAssetUpdated->value)
            ->count();
        $this->assertSame(0, $createdCountBefore);

        app(DepreciationService::class)->updateNewStandardCar(
            $asset,
            [
                'name' => '修正後PRIUS',
                'acquisition_date' => '2025-04-01',
                'first_registration_date' => null,
                'taxable_amount' => 3_200_000,
                'tax_amount' => 320_000,
            ],
            $paymentSubAccount,
            [
                'date' => '2025-04-01',
                'description' => '修正前PRIUSを購入',
            ],
            $user,
        );

        $this->assertSame(
            1,
            AuditLog::query()->where('event_type', AuditEvent::FixedAssetUpdated->value)->count(),
        );

        $auditLog = AuditLog::query()
            ->with('targets')
            ->where('event_type', AuditEvent::FixedAssetUpdated->value)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($user->id, $auditLog->actor_id);
        $this->assertSame($unit->id, $auditLog->business_unit_id);

        $subjectChanges = $auditLog->changes['subject'] ?? [];
        $this->assertSame(['修正前PRIUS', '修正後PRIUS'], $subjectChanges['name'] ?? null);
        $this->assertSame([3_000_000, 3_200_000], $subjectChanges['taxable_amount'] ?? null);
        $this->assertSame([300_000, 320_000], $subjectChanges['tax_amount'] ?? null);
        // 変更していないフィールドは含まれない
        $this->assertArrayNotHasKey('asset_category', $subjectChanges);
        $this->assertArrayNotHasKey('acquisition_date', $subjectChanges);
        $this->assertArrayNotHasKey('useful_life', $subjectChanges);
        $this->assertArrayNotHasKey('depreciation_method', $subjectChanges);

        $subjectTarget = $auditLog->targets->firstWhere('role', AuditTargetRole::Subject);
        $affectedTarget = $auditLog->targets->firstWhere('role', AuditTargetRole::Affected);

        $this->assertNotNull($subjectTarget);
        $this->assertSame($asset->getMorphClass(), $subjectTarget?->auditable_type);
        $this->assertSame((string) $asset->getKey(), $subjectTarget?->auditable_id);

        // 取得仕訳は revise されているので Affected として新しい active な仕訳が付与される
        $this->assertNotNull($affectedTarget);
        $asset->refresh();
        $newAcquisition = $asset->activeAcquisitionTransaction();
        $this->assertNotNull($newAcquisition);
        $this->assertNotSame($originalActiveAcquisitionId, $newAcquisition->getKey());
        $this->assertSame($newAcquisition->getMorphClass(), $affectedTarget?->auditable_type);
        $this->assertSame((string) $newAcquisition->getKey(), $affectedTarget?->auditable_id);
    }

    #[Test]
    public function 過年度取得の修正では取得仕訳なしのfixed_asset_updated監査ログを保存する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '過年度取得修正監査テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        $asset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear,
            $paymentSubAccount,
            [
                'name' => '過年度N-BOX',
                'acquisition_date' => '2024-10-03',
                'taxable_amount' => 2_000_000,
                'tax_amount' => 200_000,
            ],
            [
                'date' => '2024-10-03',
                'description' => '過年度N-BOX登録',
            ],
            true,
            $user,
        );

        $this->assertNull($asset->activeAcquisitionTransaction());

        app(DepreciationService::class)->updateNewLightCar(
            $asset,
            [
                'name' => '過年度N-BOX（改名）',
                'acquisition_date' => '2024-10-03',
                'first_registration_date' => null,
                'taxable_amount' => 2_000_000,
                'tax_amount' => 200_000,
            ],
            null,
            null,
            $user,
        );

        $auditLog = AuditLog::query()
            ->with('targets')
            ->where('event_type', AuditEvent::FixedAssetUpdated->value)
            ->latest('id')
            ->firstOrFail();

        $subjectChanges = $auditLog->changes['subject'] ?? [];
        $this->assertSame(['過年度N-BOX', '過年度N-BOX（改名）'], $subjectChanges['name'] ?? null);
        $this->assertArrayNotHasKey('taxable_amount', $subjectChanges);

        // 取得仕訳が無い場合は Affected が付かない
        $this->assertSame(1, $auditLog->targets->count());
        $subjectTarget = $auditLog->targets->firstWhere('role', AuditTargetRole::Subject);
        $this->assertNotNull($subjectTarget);
        $this->assertSame($asset->getMorphClass(), $subjectTarget?->auditable_type);
    }

    #[Test]
    public function update_business_usage_ratioはdepreciation_entry_updated監査ログを保存する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '減価償却監査テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        $service = app(DepreciationService::class);
        $asset = $service->registerNewStandardCar(
            $fiscalYear,
            $paymentSubAccount,
            [
                'name' => '監査ログ割合修正用PRIUS',
                'acquisition_date' => '2025-04-01',
                'taxable_amount' => 3_000_000,
                'tax_amount' => 300_000,
            ],
            [
                'date' => '2025-04-01',
                'description' => '監査ログ割合修正用PRIUSを購入',
            ],
            actor: $user,
        );

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->firstOrFail();

        $service->postWithRatio($entry, 1.0, $user);
        $entry->refresh();
        $originalTransactionId = (int) $entry->transaction_id;

        $service->updateBusinessUsageRatio($entry, 0.8, $user);

        $auditLog = AuditLog::query()
            ->with('targets')
            ->where('event_type', AuditEvent::DepreciationEntryUpdated->value)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($user->id, $auditLog->actor_id);
        $this->assertSame($unit->id, $auditLog->business_unit_id);
        $this->assertSame(['1.00', '0.80'], $auditLog->changes['subject']['business_usage_ratio'] ?? null);
        $this->assertSame([413325, 330660], $auditLog->changes['subject']['deductible_amount'] ?? null);

        $entry->refresh();
        $this->assertNotSame($originalTransactionId, (int) $entry->transaction_id);

        $subjectTarget = $auditLog->targets->firstWhere('role', AuditTargetRole::Subject);
        $affectedTarget = $auditLog->targets->firstWhere('role', AuditTargetRole::Affected);

        $this->assertNotNull($subjectTarget);
        $this->assertSame($entry->getMorphClass(), $subjectTarget?->auditable_type);
        $this->assertSame((string) $entry->getKey(), $subjectTarget?->auditable_id);

        $this->assertNotNull($affectedTarget);
        $this->assertSame($entry->transaction?->getMorphClass(), $affectedTarget?->auditable_type);
        $this->assertSame((string) $entry->transaction?->getKey(), $affectedTarget?->auditable_id);
    }
}
