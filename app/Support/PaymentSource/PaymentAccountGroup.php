<?php

namespace App\Support\PaymentSource;

use Illuminate\Support\Collection;
use Livewire\Wireable;

final class PaymentAccountGroup implements Wireable
{
    /**
     * @param  Collection<int, PaymentSubAccountOption>  $subAccounts
     */
    public function __construct(
        public readonly int $accountId,
        public readonly string $name,
        public readonly Collection $subAccounts,
    ) {}

    /**
     * @return array{accountId:int,name:string,subAccounts:list<array{id:int,accountId:int,name:string,displayName:string}>}
     */
    public function toLivewire(): array
    {
        return [
            'accountId' => $this->accountId,
            'name' => $this->name,
            'subAccounts' => $this->subAccounts
                ->map(fn (PaymentSubAccountOption $option): array => $option->toLivewire())
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array{accountId:int,name:string,subAccounts:list<array{id:int,accountId:int,name:string,displayName:string}>}  $value
     */
    public static function fromLivewire($value): self
    {
        return new self(
            accountId: (int) $value['accountId'],
            name: (string) $value['name'],
            subAccounts: collect($value['subAccounts'])
                ->map(fn (array $option): PaymentSubAccountOption => PaymentSubAccountOption::fromLivewire($option))
                ->values(),
        );
    }
}
