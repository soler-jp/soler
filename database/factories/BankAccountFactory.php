<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankAccount>
 */
class BankAccountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_unit_id' => BusinessUnit::factory(),
            'name' => $this->faker->company().'銀行',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_BUSINESS,
            'display_name' => null,
            'sort_order' => 1000,
            'is_active' => true,
            'sub_account_id' => function (array $attributes): int {
                $accountName = ($attributes['ownership_type'] ?? BankAccount::OWNERSHIP_TYPE_BUSINESS) === BankAccount::OWNERSHIP_TYPE_PERSONAL
                    ? '事業主借'
                    : 'その他の預金';
                $accountType = $accountName === '事業主借'
                    ? Account::TYPE_EQUITY
                    : Account::TYPE_ASSET;

                $account = Account::factory()->create([
                    'business_unit_id' => $attributes['business_unit_id'],
                    'name' => $accountName,
                    'type' => $accountType,
                ]);

                return $account->subAccounts()->create([
                    'name' => $attributes['name'],
                ])->id;
            },
        ];
    }
}
