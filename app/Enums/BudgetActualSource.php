<?php

namespace App\Enums;

/**
 * 実績明細（budget_actuals）の発生元。
 */
enum BudgetActualSource: string
{
    case Manual = 'manual';
    case Accounting = 'accounting';

    public function label(): string
    {
        return match ($this) {
            self::Manual => '手入力',
            self::Accounting => '会計連携',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $source) => $source->value, self::cases());
    }
}
