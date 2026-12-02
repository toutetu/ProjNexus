/**
 * 実績明細（予算タブ、登録のダイアログ、取消の確認）で共通に使う型と表示の定義。
 * 設計: materials/Design/budget-actuals/07-actual-entries.md（7章）
 */

export type BudgetActualCategory = 'outsourcing' | 'license' | 'equipment' | 'other';

export interface BudgetCategoryOption {
    value: BudgetActualCategory;
    label: string;
}

export interface BudgetActualEntry {
    id: number;
    /** 計上日（YYYY-MM-DD） */
    appliedOn: string;
    amount: number;
    /** 費目。null は未分類 */
    category: BudgetActualCategory | null;
    description: string | null;
    source: 'manual' | 'accounting';
    createdBy: string | null;
    createdAt: string | null;
    /** 取消の明細の場合、取り消した元の明細の id */
    reversesId: number | null;
    /** 取り消された明細か */
    isReversed: boolean;
    /** この利用者が取り消せるか */
    canReverse: boolean;
}

/** 予算タブとダイアログで使う案件の値 */
export interface BudgetProjectSummary {
    id: number;
    title: string;
    projectCode: string | null;
    primaryAssignee: string | null;
    budgetAmount: number | null;
    actualAmount: number | null;
    /** 計上日の下限（承認日、YYYY-MM-DD） */
    approvedOn: string | null;
}

export const UNCATEGORIZED_LABEL = '未分類';

/** 実績合計の上限は、確定予算のこの倍数（サーバーの BudgetActualService と同じ） */
export const TOTAL_LIMIT_MULTIPLIER = 2;

/** 摘要の最大文字数（サーバーの StoreBudgetActualRequest と同じ） */
export const DESCRIPTION_MAX = 100;

/** 費目の色（チップと内訳のバー） */
export const CATEGORY_STYLE: Record<BudgetActualCategory | 'none', { chip: string; bar: string }> = {
    outsourcing: { chip: 'border-sky-200 bg-sky-50 text-sky-800', bar: 'bg-sky-500' },
    license: { chip: 'border-violet-200 bg-violet-50 text-violet-800', bar: 'bg-violet-500' },
    equipment: { chip: 'border-emerald-200 bg-emerald-50 text-emerald-800', bar: 'bg-emerald-500' },
    other: { chip: 'border-gray-200 bg-gray-100 text-gray-700', bar: 'bg-gray-400' },
    none: { chip: 'border-dashed border-gray-300 bg-white text-gray-500', bar: 'bg-gray-300' },
};

export const categoryLabel = (
    category: BudgetActualCategory | null,
    options: BudgetCategoryOption[],
): string =>
    category === null
        ? UNCATEGORIZED_LABEL
        : (options.find((option) => option.value === category)?.label ?? category);

export const formatYen = (value: number | null): string =>
    value === null ? '—' : `¥${Math.trunc(value).toLocaleString('ja-JP')}`;

/** 符号付きの金額（取消は −） */
export const formatSignedAmount = (value: number): string =>
    `${value < 0 ? '−' : ''}${Math.abs(Math.trunc(value)).toLocaleString('ja-JP')}`;

/** YYYY-MM-DD → YYYY/MM/DD */
export const formatDate = (value: string | null): string => (value ? value.replaceAll('-', '/') : '—');

/** 消費率（%、小数1桁） */
export const consumptionRate = (actual: number | null, budget: number | null): number =>
    budget && budget > 0 ? Math.round(((actual ?? 0) / budget) * 1000) / 10 : 0;

/**
 * 消費率の色。予算一覧の区分（60% 未満、60〜86%、86〜100%、100% 超）と同じ境界。
 */
export const consumptionTone = (rate: number): { bar: string; text: string } => {
    if (rate > 100) return { bar: 'bg-brand-red', text: 'text-brand-red' };
    if (rate >= 86) return { bar: 'bg-[#F59E0B]', text: 'text-[#92400E]' };
    if (rate >= 60) return { bar: 'bg-brand-blue', text: 'text-brand-blue' };
    return { bar: 'bg-[#16A34A]', text: 'text-[#166534]' };
};

/** 今日の日付（YYYY-MM-DD、利用者の端末の日付） */
export const todayString = (): string => {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${now.getFullYear()}-${month}-${day}`;
};
