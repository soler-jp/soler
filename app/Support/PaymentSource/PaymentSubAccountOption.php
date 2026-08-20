<?php

namespace App\Support\PaymentSource;

use Livewire\Wireable;

final class PaymentSubAccountOption implements Wireable
{
    public function __construct(
        public readonly int $id,
        public readonly int $accountId,
        public readonly string $name,
        public readonly string $displayName,
    ) {}

    /**
     * @return array{id:int,accountId:int,name:string,displayName:string}
     */
    public function toLivewire(): array
    {
        return [
            'id' => $this->id,
            'accountId' => $this->accountId,
            'name' => $this->name,
            'displayName' => $this->displayName,
        ];
    }

    /**
     * @param  array{id:int,accountId:int,name:string,displayName:string}  $value
     */
    public static function fromLivewire($value): self
    {
        return new self(
            id: (int) $value['id'],
            accountId: (int) $value['accountId'],
            name: (string) $value['name'],
            displayName: (string) $value['displayName'],
        );
    }
}
