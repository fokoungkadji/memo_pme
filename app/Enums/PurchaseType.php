<?php

namespace App\Enums;

enum PurchaseType: string
{
    case CreditPack = 'credit_pack';
    case Subscription = 'subscription';
}
