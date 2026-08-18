<?php

namespace Tests\Feature;

use App\Auditing\AuditEvent;
use App\Auditing\AuditTargetRole;
use App\Models\AuditLog;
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
}
