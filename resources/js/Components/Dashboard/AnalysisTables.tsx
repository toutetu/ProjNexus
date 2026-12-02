import { Link, router } from '@inertiajs/react';

import { cn } from '@/lib/utils';

import { formatRate, formatSignedYen, formatYen } from './budgetChartStyle';

export interface AnalysisSummary {
    count: number;
    budget: number;
    actual: number;
    rate: number;
    alertCount: number;
}

export interface DepartmentAnalysisRow extends AnalysisSummary {
    id: number;
    name: string;
    isOwn: boolean;
    drillable: boolean;
}

export interface ProjectAnalysisRow {
    id: number;
    title: string;
    approvedOn: string;
    isCompleted: boolean;
    budget: number;
    actual: number;
    rate: number;
}

// 1画面に収めるため、行を詰める（1行 約29px）。折り返さない
export const ANALYSIS_TH = 'whitespace-nowrap px-2 py-1 font-medium shadow-[inset_0_-1px_0_#DEE2E6]';
export const ANALYSIS_TD = 'whitespace-nowrap px-2 py-1';
export const ANALYSIS_TD_NUM = 'whitespace-nowrap px-2 py-1 text-right font-mono';
/** 表を囲む領域。高さを合わせる表示では、この領域の中だけを縦にスクロールする */
export const ANALYSIS_TABLE_WRAP = 'overflow-x-auto fit:min-h-0 fit:flex-1 fit:overflow-auto';
export const ANALYSIS_TABLE = 'w-full text-[13px] leading-5';
/** 見出しの行。縦にスクロールしても表示したままにする */
export const ANALYSIS_THEAD = 'sticky top-0 z-[1] bg-white';
export const ANALYSIS_THEAD_ROW = 'text-left text-xs text-brand-muted';

const TH = ANALYSIS_TH;
const TD = ANALYSIS_TD;
const TD_NUM = ANALYSIS_TD_NUM;

const rateClass = (rate: number): string =>
    rate > 100 ? 'font-semibold text-brand-red' : rate >= 70 ? 'text-amber-700' : 'text-brand-dark';

const diffClass = (diff: number): string => (diff > 0 ? 'text-brand-red' : 'text-brand-muted');

/** 部門別の表。案件別の内訳を表示できる部門の行は、クリックすると部門を選ぶ */
export function DepartmentTable({
    rows,
    summary,
    onSelect,
}: {
    rows: DepartmentAnalysisRow[];
    summary: AnalysisSummary;
    onSelect: (row: DepartmentAnalysisRow) => void;
}) {
    return (
        <div className={ANALYSIS_TABLE_WRAP}>
            <table className={ANALYSIS_TABLE}>
                <thead className={ANALYSIS_THEAD}>
                    <tr className={ANALYSIS_THEAD_ROW}>
                        <th className={TH}>部門</th>
                        <th className={cn(TH, 'text-right')}>案件数</th>
                        <th className={cn(TH, 'text-right')}>予算</th>
                        <th className={cn(TH, 'text-right')}>実績</th>
                        <th className={cn(TH, 'text-right')}>差額</th>
                        <th className={cn(TH, 'text-right')}>消費率</th>
                        <th className={cn(TH, 'text-right')}>70%以上</th>
                        <th className={cn(TH, 'w-20 text-right')}>
                            <span className="sr-only">内訳</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-brand-border">
                    {rows.map((row) => (
                        <tr
                            key={row.id}
                            onClick={row.drillable ? () => onSelect(row) : undefined}
                            className={cn(row.drillable && 'cursor-pointer transition-colors hover:bg-brand-bg/60')}
                        >
                            <td className={cn(TD, 'font-medium text-brand-dark')}>
                                {row.name}
                                {row.isOwn && (
                                    <span className="ml-2 rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-semibold text-brand-blue">
                                        自部門
                                    </span>
                                )}
                            </td>
                            <td className={TD_NUM}>{row.count}</td>
                            <td className={TD_NUM}>{formatYen(row.budget)}</td>
                            <td className={TD_NUM}>{formatYen(row.actual)}</td>
                            <td className={cn(TD_NUM, diffClass(row.actual - row.budget))}>{formatSignedYen(row.actual - row.budget)}</td>
                            <td className={cn(TD_NUM, rateClass(row.rate))}>{formatRate(row.rate)}</td>
                            <td className={TD_NUM}>{row.alertCount}</td>
                            <td className={cn(TD, 'text-right')}>
                                {row.drillable && (
                                    <button
                                        type="button"
                                        onClick={(event) => {
                                            event.stopPropagation();
                                            onSelect(row);
                                        }}
                                        className="text-xs font-medium text-brand-blue hover:underline"
                                    >
                                        内訳 →
                                    </button>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    <tr className="border-t-2 border-brand-border font-semibold">
                        <td className={cn(TD, 'text-brand-dark')}>合計</td>
                        <td className={TD_NUM}>{summary.count}</td>
                        <td className={TD_NUM}>{formatYen(summary.budget)}</td>
                        <td className={TD_NUM}>{formatYen(summary.actual)}</td>
                        <td className={cn(TD_NUM, diffClass(summary.actual - summary.budget))}>{formatSignedYen(summary.actual - summary.budget)}</td>
                        <td className={cn(TD_NUM, rateClass(summary.rate))}>{formatRate(summary.rate)}</td>
                        <td className={TD_NUM}>{summary.alertCount}</td>
                        <td />
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}

/** 案件別の表（消費率の高い順）。行をクリックすると、案件詳細の予算タブに移る */
export function ProjectTable({ rows }: { rows: ProjectAnalysisRow[] }) {
    const detailHref = (id: number) => route('projects.show', { project: id, detailTab: 'budget' });

    return (
        <div className={ANALYSIS_TABLE_WRAP}>
            <table className={ANALYSIS_TABLE}>
                <thead className={ANALYSIS_THEAD}>
                    <tr className={ANALYSIS_THEAD_ROW}>
                        <th className={TH}>案件名</th>
                        <th className={TH}>承認日</th>
                        <th className={TH}>状況</th>
                        <th className={cn(TH, 'text-right')}>予算</th>
                        <th className={cn(TH, 'text-right')}>実績</th>
                        <th className={cn(TH, 'text-right')}>差額</th>
                        <th className={cn(TH, 'text-right')}>消費率</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-brand-border">
                    {rows.map((row) => (
                        <tr
                            key={row.id}
                            onClick={(event) => {
                                if ((event.target as Element).closest('a')) return;
                                router.visit(detailHref(row.id));
                            }}
                            className="cursor-pointer transition-colors hover:bg-brand-bg/60"
                        >
                            <td className="w-full max-w-0 truncate px-2 py-1 font-medium text-brand-dark" title={row.title}>
                                <Link href={detailHref(row.id)} className="hover:text-brand-blue hover:underline">
                                    {row.title}
                                </Link>
                            </td>
                            <td className={cn(TD, 'font-mono text-brand-muted')}>{row.approvedOn.replaceAll('-', '/')}</td>
                            <td className={TD}>
                                <span
                                    className={cn(
                                        'inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold',
                                        row.isCompleted ? 'bg-green-50 text-green-700' : 'bg-blue-50 text-blue-700',
                                    )}
                                >
                                    {row.isCompleted ? '完了' : '進行中'}
                                </span>
                            </td>
                            <td className={TD_NUM}>{formatYen(row.budget)}</td>
                            <td className={TD_NUM}>{formatYen(row.actual)}</td>
                            <td className={cn(TD_NUM, diffClass(row.actual - row.budget))}>{formatSignedYen(row.actual - row.budget)}</td>
                            <td className={cn(TD_NUM, rateClass(row.rate))}>{formatRate(row.rate)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
