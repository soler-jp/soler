<?php

namespace App\TodoHandlers;

use App\Models\CreditCard;
use App\Models\Todo;

class PrivateCreditCardTodoHandler extends BusinessCreditCardTodoHandler
{
    public const TODO_TYPE = Todo::TODO_TYPE_WIZARD_PRIVATE_CREDIT_CARD;

    protected function ownershipType(): string
    {
        return CreditCard::OWNERSHIP_TYPE_PERSONAL;
    }
}
