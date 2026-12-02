// 予算と実績のグラフで共通の色（白黒印刷でも見分けやすい濃淡にしている）
export const BUDGET_COLORS = {
    budget: '#106EBE',
    actual: '#F09595',
    actualDot: '#E24B4A',
    over: '#A32D2D',
    capLine: '#444441',
} as const;

export const formatManYen = (yen: number): string =>
    Math.round(yen / 10000).toLocaleString('ja-JP');

/** 表の金額（円）。例：59,000,000 */
export const formatYen = (yen: number): string => Math.round(yen).toLocaleString('ja-JP');

/** 差額（円）。超過は「+」、不足は「−」を付ける */
export const formatSignedYen = (yen: number): string => {
    const rounded = Math.round(yen);
    const sign = rounded > 0 ? '+' : rounded < 0 ? '−' : '';
    return `${sign}${Math.abs(rounded).toLocaleString('ja-JP')}`;
};

export const formatRate = (rate: number): string => `${rate.toFixed(1)}%`;

/** 「2026/04」を「4月」と表示する（ダッシュボードの月次グラフ） */
export const formatMonthShort = (month: string | undefined): string =>
    month ? `${Number(month.split('/')[1])}月` : '';

/**
 * 横軸の月の表示。すべて同じ年なら「6月」、年をまたぐ場合は「25/12」とする。
 */
export const monthTickFormatter = (months: string[]) => {
    const sameYear = new Set(months.map((month) => month.slice(0, 4))).size <= 1;
    return (month: string | undefined): string => {
        if (!month) return '';
        if (sameYear) return formatMonthShort(month);
        const [year, mon] = month.split('/');
        return `${year.slice(2)}/${mon}`;
    };
};

/** 「2026/04」を URL の形「2026-04」にする */
/** 横軸に表示する月の数の上限。これより多いときは、目盛りを間引く */
export const MAX_MONTH_TICKS = 13;

/** 月の数に応じた目盛りの間隔（1 なら毎月、3 なら3か月ごと） */
export const monthTickStep = (count: number): number => Math.max(1, Math.ceil(count / MAX_MONTH_TICKS));

export const toMonthParam = (month: string): string => month.replace('/', '-');
