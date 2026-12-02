<?php

namespace App\Enums;

/**
 * 実績明細（budget_actuals）の費目。NULL は未分類（この区分より前に登録された明細など）。
 *
 * 設計: materials/Design/budget-actuals/07-actual-entries.md（5.2）
 */
enum BudgetActualCategory: string
{
    case Outsourcing = 'outsourcing';
    case License = 'license';
    case Equipment = 'equipment';
    case Other = 'other';

    /** 費目のない明細の表示名 */
    public const UNCATEGORIZED_LABEL = '未分類';

    public function label(): string
    {
        return match ($this) {
            self::Outsourcing => '外注費',
            self::License => 'ライセンス費',
            self::Equipment => '機材費',
            self::Other => 'その他',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $category) => $category->value, self::cases());
    }

    /**
     * 画面の選択肢（値と表示名）。
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $category) => [
            'value' => $category->value,
            'label' => $category->label(),
        ], self::cases());
    }
}
