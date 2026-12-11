<?php

namespace App\Enums;

/**
 * Why a points transaction was written. New paid features add a reason here
 * so the balance column always has an auditable ledger behind it.
 */
enum PointReason: string
{
    case Welcome = 'welcome';
    case TelegramExtract = 'telegram_extract';
    case TelegramRefund = 'telegram_refund';
    case Adjustment = 'adjustment';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $reason) => $reason->value, self::cases());
    }
}
