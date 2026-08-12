<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\CreditCard;
use App\Models\CreditCardImportBatch;
use App\Models\CreditCardStatement;
use App\Models\CreditCardStatementLine;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CreditCardModelsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 事業体に紐づくクレジットカードを作成できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults([
            'name' => 'クレジットカード作成テスト',
        ]);
        $liabilityAccount = $businessUnit->getAccountByName('未払金');

        $creditCard = $businessUnit->createCreditCard([
            'name' => '事業用Orico',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
        ], $user);

        $this->assertTrue($businessUnit->creditCards->contains($creditCard));
        $this->assertTrue($creditCard->requiresFullRegistration());
        $this->assertSame('Orico VISA ****8765', $creditCard->display_label);
        $this->assertNotNull($creditCard->liability_sub_account_id);
        $this->assertDatabaseHas('sub_accounts', [
            'id' => $creditCard->liability_sub_account_id,
            'account_id' => $liabilityAccount?->id,
            'name' => '事業用Orico',
        ]);
    }

    #[Test]
    public function 必須項目が揃っていればクレジットカードのバリデーションに成功する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults([
            'name' => 'カード検証成功テスト',
        ]);
        $liabilitySubAccount = $businessUnit->getAccountByName('未払金')
            ?->subAccounts()
            ->firstOrFail();

        $validated = CreditCard::validate([
            'business_unit_id' => $businessUnit->id,
            'name' => '事業用Orico',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'liability_sub_account_id' => $liabilitySubAccount->id,
            'is_active' => true,
        ]);

        $this->assertSame($businessUnit->id, $validated['business_unit_id']);
        $this->assertSame('事業用Orico', $validated['name']);
        $this->assertSame($liabilitySubAccount->id, $validated['liability_sub_account_id']);
    }

    #[Test]
    public function 同じ事業体でクレジットカード名が重複するとバリデーションエラーになる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults([
            'name' => 'カード重複テスト',
        ]);

        CreditCard::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => '重複カード',
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('【重複カード】はすでに使われているので使用できません');

        CreditCard::validate([
            'business_unit_id' => $businessUnit->id,
            'name' => '重複カード',
            'issuer_name' => 'Orico',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
        ]);
    }

    #[Test]
    public function 他事業体の補助科目を指定するとバリデーションエラーになる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults([
            'name' => 'カード補助科目テスト',
        ]);
        $otherUser = User::factory()->create();
        $otherBusinessUnit = $otherUser->createBusinessUnitWithDefaults([
            'name' => '別事業体',
        ]);
        $otherLiabilitySubAccount = $otherBusinessUnit->getAccountByName('未払金')
            ?->subAccounts()
            ->firstOrFail();

        $this->expectException(ValidationException::class);

        CreditCard::validate([
            'business_unit_id' => $businessUnit->id,
            'name' => '別事業体補助科目カード',
            'issuer_name' => 'Orico',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'liability_sub_account_id' => $otherLiabilitySubAccount->id,
        ]);
    }

    #[Test]
    public function 所有者でないユーザーは事業体にクレジットカードを追加できない(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $owner->createBusinessUnitWithDefaults([
            'name' => 'カード認可テスト',
        ]);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('この事業体にクレジットカードを追加する権限がありません。');

        $businessUnit->createCreditCard([
            'name' => '不正カード',
            'issuer_name' => 'Orico',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
        ], $otherUser);
    }

    #[Test]
    public function 個人カード明細行は私用扱いで保持できる(): void
    {
        $businessUnit = BusinessUnit::factory()->create();

        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
        ]);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
        ]);

        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'status' => CreditCardStatementLine::STATUS_PRIVATE,
        ]);

        $this->assertFalse($line->isRegistered());
        $this->assertFalse($line->isReviewPending());
        $this->assertTrue($line->isResolved());
    }

    #[Test]
    public function 個人カード作成時は事業主貸の補助科目を自動作成する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults([
            'name' => '個人カード補助科目テスト',
        ]);
        $ownerDrawAccount = $businessUnit->getAccountByName('事業主貸');

        $creditCard = $businessUnit->createCreditCard([
            'name' => '家計Visa',
            'issuer_name' => 'Visa',
            'network' => 'visa',
            'last_four' => '4321',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
            'parser_key' => 'generic_csv_v1',
        ], $user);

        $this->assertNotNull($creditCard->owner_draw_sub_account_id);
        $this->assertDatabaseHas('sub_accounts', [
            'id' => $creditCard->owner_draw_sub_account_id,
            'account_id' => $ownerDrawAccount?->id,
            'name' => '家計Visa',
        ]);
    }

    #[Test]
    public function 事業用カード作成時は未払金の補助科目を自動作成する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults([
            'name' => '事業用カード補助科目テスト',
        ]);
        $liabilityAccount = $businessUnit->getAccountByName('未払金');

        $creditCard = $businessUnit->createCreditCard([
            'name' => '事業用Master',
            'issuer_name' => 'Master',
            'network' => 'mastercard',
            'last_four' => '1234',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'generic_csv_v1',
        ], $user);

        $this->assertNotNull($creditCard->liability_sub_account_id);
        $this->assertDatabaseHas('sub_accounts', [
            'id' => $creditCard->liability_sub_account_id,
            'account_id' => $liabilityAccount?->id,
            'name' => '事業用Master',
        ]);
    }

    #[Test]
    public function 未レビュー行が残る明細は完了できない(): void
    {
        $businessUnit = BusinessUnit::factory()->create();
        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
        ]);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
        ]);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'status' => CreditCardStatementLine::STATUS_REGISTERED,
        ]);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
        ]);

        $this->assertFalse($statement->canBeCompleted());
        $this->assertSame(CreditCardStatement::STATUS_REVIEWING, $statement->fresh()->computed_status);
    }

    #[Test]
    public function 明細の進捗状態を明細行から自動算出できる(): void
    {
        $statement = CreditCardStatement::factory()->create();

        $this->assertSame(CreditCardStatement::STATUS_EMPTY, $statement->computed_status);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
        ]);

        $this->assertSame(CreditCardStatement::STATUS_IMPORTED, $statement->fresh()->computed_status);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'status' => CreditCardStatementLine::STATUS_REGISTERED,
        ]);

        $this->assertSame(CreditCardStatement::STATUS_REVIEWING, $statement->fresh()->computed_status);

        CreditCardStatementLine::query()
            ->where('credit_card_statement_id', $statement->id)
            ->where('status', CreditCardStatementLine::STATUS_UNREVIEWED)
            ->update(['status' => CreditCardStatementLine::STATUS_PRIVATE]);

        $this->assertSame(CreditCardStatement::STATUS_COMPLETED, $statement->fresh()->computed_status);
    }

    #[Test]
    public function 取込バッチと登録済み取引を明細行に関連付けできる(): void
    {
        $user = User::factory()->create();
        $businessUnit = BusinessUnit::factory()->create([
            'responsible_user_id' => $user->id,
        ]);
        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $businessUnit->id,
        ]);
        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
        ]);
        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'uploaded_by' => $user->id,
        ]);
        $transaction = Transaction::factory()->create([
            'credit_card_import_batch_id' => $batch->id,
        ]);

        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'transaction_id' => $transaction->id,
            'reviewed_by' => $user->id,
            'status' => CreditCardStatementLine::STATUS_REGISTERED,
        ]);

        $this->assertTrue($batch->isFinished());
        $this->assertTrue($line->isResolved());
        $this->assertTrue($batch->lines->contains($line));
        $this->assertTrue($transaction->creditCardStatementLines->contains($line));
    }

    #[Test]
    public function バッチを無効化すると関連明細行と取引も無効化される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults([
            'name' => 'バッチ無効化テスト',
        ]);
        $fiscalYear = $businessUnit->createFiscalYear(2025, $user);
        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $businessUnit->id,
        ]);
        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
        ]);
        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
        ]);
        $transaction = Transaction::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'credit_card_import_batch_id' => $batch->id,
        ]);
        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'transaction_id' => $transaction->id,
            'status' => CreditCardStatementLine::STATUS_REGISTERED,
        ]);

        $batch->deactivate($user, 'CSV修正版を再アップロード');

        $this->assertFalse($batch->fresh()->is_active);
        $this->assertFalse($line->fresh()->is_active);
        $this->assertFalse($transaction->fresh()->is_active);
        $this->assertSame($user->id, $batch->fresh()->deactivated_by);
        $this->assertSame('CSV修正版を再アップロード', $transaction->fresh()->deactivation_reason);
    }

    #[Test]
    public function 他ユーザーはバッチを無効化できない(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults([
            'name' => 'バッチ認可テスト',
        ]);
        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $businessUnit->id,
        ]);
        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
        ]);
        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
        ]);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('このクレジットカード取込バッチを無効化する権限がありません。');

        $batch->deactivate($otherUser, '不正な無効化');
    }

    #[Test]
    public function 明細の進捗計算はactiveな明細行だけを見る(): void
    {
        $statement = CreditCardStatement::factory()->create();

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => false,
        ]);

        $this->assertSame(CreditCardStatement::STATUS_EMPTY, $statement->fresh()->computed_status);
    }
}
